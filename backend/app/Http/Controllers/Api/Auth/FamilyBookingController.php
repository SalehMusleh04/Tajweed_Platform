<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Review;
use App\Models\SubscriptionPlan;
use App\Services\BookingAccess;
use App\Services\BookingSchedule;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\StripeCheckout;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FamilyBookingController extends Controller
{
    public function __construct(private BookingAccess $access, private BookingSchedule $schedule, private BookingService $bookings) {}

    public function subscriptions(Request $request, int $student)
    {
        $child = $this->access->student($request->user(),$student);
        $plans = SubscriptionPlan::where('is_active',true)->whereIn('duration_months',[1,3,6,12])
            ->orderBy('duration_months')->get(['id','name','price_jod','credits','duration_months']);
        return response()->json(['data'=>[
            'plans'=>$plans,'subscriptions'=>$child->subscriptions()->with('plan:id,name')->orderByDesc('id')->paginate(15),
        ]]);
    }

    public function checkout(Request $request, int $student, StripeCheckout $stripe)
    {
        $this->access->student($request->user(),$student);
        $data = $request->validate(['plan_id'=>'required|integer','request_id'=>'required|uuid','amount'=>'missing','credits'=>'missing']);
        return response()->json(['data'=>$stripe->start($request->user(),$student,$data['plan_id'],$data['request_id'])],201);
    }

    public function webhook(Request $request, StripeCheckout $stripe)
    {
        $stripe->webhook($request->getContent(),$request->header('Stripe-Signature',''));
        return response()->noContent();
    }

    public function payments(Request $request, int $student, PaymentService $service)
    {
        $this->access->student($request->user(),$student);
        $page = Payment::where('payer_id',$request->user()->id)->where(fn ($query) => $query
            ->where('checkout_child_id', $student)->orWhere(fn ($query) => $query->whereNull('checkout_child_id')
                ->whereRelation('subscription', 'owner_id', $student)))
            ->with('subscription')->orderByDesc('id')->paginate(15)
            ->through(fn (Payment $payment) => [
                ...$payment->only(['id','amount','currency','status','paid_at','plan_id','subscription_id']),
                'refund_eligibility'=>$service->refundEligibility($payment),
            ]);
        return response()->json($page);
    }

    public function offerings(Request $request, int $student)
    {
        $this->access->student($request->user(),$student);
        $filters = $request->validate(['level'=>'sometimes|in:تأسيسي,تكميلي,متقدم','topic_id'=>'sometimes|integer','duration'=>'sometimes|in:30,45,60',
            'curriculum_lesson_id'=>'sometimes|integer']);
        $records = $this->schedule->offerings()->with(['teacher:id,first_name,last_name','teacher.teacherProfile:user_id,bio,experience_years','topic:id,name,level','curriculumLesson:id,title'])
            ->when(isset($filters['level']),fn ($q) => $q->whereRelation('topic','level',$filters['level']))
            ->when(isset($filters['duration']),fn ($q) => $q->where('duration_minutes',$filters['duration']))
            ->when(isset($filters['topic_id']),fn ($q) => $q->where('topic_id',$filters['topic_id']))
            ->when(isset($filters['curriculum_lesson_id']),fn ($q) => $q->where('curriculum_lesson_id',$filters['curriculum_lesson_id']))
            ->select(['id','teacher_id','topic_id','curriculum_lesson_id','title','duration_minutes','price_credits'])
            ->addSelect([
                'teacher_review_count' => Review::selectRaw('COUNT(*)')->whereColumn('reviews.teacher_id', 'lessons.teacher_id'),
                'teacher_rating' => Review::selectRaw('AVG(rating)')->whereColumn('reviews.teacher_id', 'lessons.teacher_id'),
            ])->orderByDesc('id')->paginate(20);
        return response()->json($records);
    }

    public function slots(Request $request, int $student, int $lesson)
    {
        $this->access->student($request->user(),$student);
        $date = $request->validate(['date'=>'required|date_format:Y-m-d'])['date'];
        $record = $this->schedule->offerings()->with('teacher.teacherProfile')->findOrFail($lesson);
        $day = CarbonImmutable::parse($date, Booking::REPORTING_TIMEZONE)->startOfDay();
        $times = [];
        for ($time=$day; $time->lt($day->addDay()); $time=$time->addMinutes(15)) {
            if ($this->schedule->covers($record,$student,$time)) $times[] = $time->utc()->toISOString();
        }
        return response()->json(['data'=>['slots'=>$times,'trial_available'=>$this->schedule->trialAvailable($record,$student)]]);
    }

    public function index(Request $request, int $student)
    {
        $record = $this->access->student($request->user(),$student);
        $filters = $request->validate([
            'status' => 'sometimes|in:reserved,confirmed,awaiting_approval,completed,cancelled,disputed,no_show',
            'period' => 'sometimes|in:upcoming,history', 'reviews' => 'sometimes|boolean',
        ]);
        $actor = $request->user();
        $page = $record->studentBookings()
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(($filters['period'] ?? null) === 'upcoming', fn ($query) => $query->where('starts_at', '>', now())->whereIn('status', Booking::UPCOMING_STATUSES))
            ->when(($filters['period'] ?? null) === 'history', fn ($query) => $query->where(fn ($query) =>
                $query->where('starts_at', '<=', now())->orWhereNotIn('status', ['reserved', 'confirmed'])))
            ->when(!empty($filters['reviews']), fn ($query) => $query->where('status', 'completed'))
            ->with(['lesson:id,title,teacher_id,duration_minutes', 'lesson.teacher:id,first_name,last_name',
                'review' => fn ($query) => $query->where('reviewer_id', $request->user()->id)->select('id', 'booking_id', 'rating', 'comment')])
            ->withExists('review')->orderByDesc('id')->paginate(15)->through(function (Booking $booking) use ($actor) {
                $canManage = (int) $booking->booked_by_id === (int) $actor->id;
                return [
                    ...$booking->only(['id', 'lesson_id', 'starts_at', 'ends_at', 'status', 'review_exists', 'is_trial']),
                    'lesson' => $booking->lesson,
                    'review' => $booking->review,
                    'can_manage' => $canManage,
                    'price_credits' => $canManage ? $booking->price_credits : null,
                    'meeting_url' => $booking->studentMeetingUrl(),
                ];
            });
        return response()->json($page);
    }

    public function reserve(Request $request, int $student)
    {
        $this->access->student($request->user(),$student);
        $data = $request->validate(['lesson_id'=>'required|integer','starts_at'=>'required|date_format:Y-m-d\TH:i:sP',
            'trial'=>'required|boolean','subscription_id'=>'required_if:trial,false|prohibited_if:trial,true|integer',
            'price_credits'=>'missing']);
        $booking = $this->bookings->reserve($request->user(),$student,$data['lesson_id'],
            CarbonImmutable::parse($data['starts_at'])->utc(),$data['subscription_id'] ?? null,(bool) $data['trial']);
        return response()->json(['data'=>$booking],201);
    }

    public function reschedule(Request $request, int $student, int $booking)
    {
        $record = $this->record($request,$student,$booking);
        $start = $request->validate(['starts_at'=>'required|date_format:Y-m-d\TH:i:sP'])['starts_at'];
        return response()->json(['data'=>$this->bookings->reschedule($request->user(),$record,CarbonImmutable::parse($start)->utc())]);
    }

    public function cancel(Request $request, int $student, int $booking)
    {
        $reason = $request->validate(['reason'=>'required|string|max:1000'])['reason'];
        return $this->mutate($request,$student,$booking,fn ($record) =>
            $this->bookings->cancel($record,$request->user()->id,'student',$reason));
    }

    public function dispute(Request $request, int $student, int $booking)
    {
        return $this->mutate($request,$student,$booking,$this->bookings->dispute(...));
    }

    public function review(Request $request, int $student, int $booking)
    {
        $data = $request->validate(['rating'=>'required|integer|between:1,5','comment'=>'nullable|string|max:3000']);
        return $this->mutate($request,$student,$booking,function (Booking $record) use ($request,$data): Review {
            $locked = Booking::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless($locked->status === 'completed' && !$locked->review()->exists(),409);
            $review = new Review($data);
            $review->forceFill(['booking_id'=>$locked->id,'teacher_id'=>$locked->lesson->teacher_id,'reviewer_id'=>$request->user()->id])->save();
            return $review;
        },201);
    }

    private function record(Request $request,int $student,int $booking): Booking
    {
        return $this->access->student($request->user(),$student)->studentBookings()
            ->where('booked_by_id',$request->user()->id)->findOrFail($booking);
    }

    private function mutate(Request $request,int $student,int $booking,callable $operation,int $status=200)
    {
        $data = DB::transaction(function () use ($request,$student,$booking,$operation) {
            $this->access->lock($request->user(),$student);
            return $operation($this->record($request,$student,$booking));
        },3);
        return response()->json(['data'=>$data],$status);
    }
}
