<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use App\Models\User;
use App\Services\BookingAccess;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentBookingController extends Controller
{
    private const UTC_TIMESTAMP = 'required|date_format:Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s.u\Z';

    public function __construct(private BookingService $service, private BookingAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $filters = $request->validate(['category' => 'sometimes|in:upcoming,awaiting_approval,completed,cancelled,all',
            'kind' => 'sometimes|in:paid,trial', 'page' => 'sometimes|integer|min:1']);
        $category = $filters['category'] ?? 'upcoming';
        $query = $this->bookings($student);
        if ($category === 'upcoming') {
            $query->whereIn('status', Booking::UPCOMING_STATUSES)->where('ends_at', '>', now());
        } elseif ($category !== 'all') {
            $query->where('status', $category);
        }
        if (isset($filters['kind'])) $query->where('is_trial', $filters['kind'] === 'trial');
        $direction = $category === 'upcoming' ? 'asc' : 'desc';
        $page = $query->withExists('review')->orderBy('starts_at', $direction)->orderBy('id', $direction)->paginate(8);
        return $this->respond(['data' => $page->map(fn (Booking $booking) => [...$this->summary($booking),
                'can_review' => $this->canReview($student, $booking)]),
            'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'timezone' => $this->timezone($student)]);
    }

    public function show(Request $request, int $booking): JsonResponse
    {
        $student = $this->student($request);
        $record = $this->bookings($student)->with('subscription:id,owner_id,starts_at,expires_at,status,credits_reserved')
            ->withExists('review')->findOrFail($booking);
        $canManage = (int) $record->booked_by_id === $student->id;
        $ownsSubscription = (int) $record->subscription?->owner_id === $student->id;
        $canSettle = $record->is_trial ? bccomp($record->price_credits, '0', 2) === 0
            : $ownsSubscription && bccomp($record->subscription->credits_reserved, $record->price_credits, 2) >= 0;
        $cancel = $canManage && $canSettle && $this->service->canCancel($record);
        $meeting = $record->studentMeetingUrl();
        return $this->respond(['data' => [
            ...$this->summary($record),
            'timezone' => $this->timezone($student), 'calendar_timezone' => Booking::REPORTING_TIMEZONE,
            'today' => now(Booking::REPORTING_TIMEZONE)->toDateString(),
            'last_day' => now(Booking::REPORTING_TIMEZONE)->addDays(30)->toDateString(),
            'topic' => $record->lesson->topic?->name, 'level' => $record->lesson->topic?->level,
            'curriculum_lesson_id' => $record->lesson->curriculum_lesson_id,
            'meeting_url' => $meeting,
            'review_submitted' => $canManage && (bool) $record->review_exists,
            'actions' => ['cancel' => $cancel, 'reschedule' => $canManage && (bool) $this->service->reschedulableOffering($record),
                'dispute' => $canManage && $this->service->canDispute($record),
                'review' => $this->canReview($student, $record)],
            'dispute_until' => $record->status === 'awaiting_approval' ? $record->teacher_confirmed_at?->copy()->addHours(24) : null,
            ...($canManage && !$record->is_trial && $ownsSubscription
                ? ['credits' => $this->credits($record), 'cancellation_penalty' => $cancel ? $this->service->cancellationPenalty($record, 'student') : null] : []),
        ]]);
    }

    public function reviews(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $request->validate(['page' => 'sometimes|integer|between:1,100000']);
        $page = Review::query()->where('reviewer_id', $student->id)
            ->whereHas('booking', fn ($query) => $query->where('student_id', $student->id)->where('booked_by_id', $student->id))
            ->with(['booking.lesson.curriculumLesson:id,title',
                'booking.lesson.teacher' => fn ($query) => $query->withTrashed(),
                'booking.lesson.teacher.teacherProfile:user_id,approval_status'])
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(8);

        return $this->respond(['data' => $page->map(fn (Review $review) => [
            ...$review->only(['id', 'rating', 'comment', 'created_at']),
            'booking' => $this->summary($review->booking),
        ]), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'timezone' => $this->timezone($student)]);
    }

    public function storeReview(Request $request, int $booking): JsonResponse
    {
        $student = $this->student($request);
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:3000']);
        $review = DB::transaction(function () use ($request, $booking, $student, $data) {
            $this->access->lock($student, $student->id);
            $record = $this->manageable($request, $booking, lock: true);
            abort_unless($record->status === 'completed' && !$record->review()->exists(), 409);

            $review = new Review($data);
            $review->forceFill(['booking_id' => $record->id, 'teacher_id' => $record->lesson->teacher_id,
                'reviewer_id' => $student->id])->save();

            return $review;
        }, 3);

        return $this->respond(['data' => $review], 201);
    }

    private function canReview(User $student, Booking $booking): bool
    {
        return (int) $booking->booked_by_id === $student->id
            && $booking->status === 'completed' && !$booking->review_exists;
    }

    public function slots(Request $request, int $booking): JsonResponse
    {
        $record = $this->manageable($request, $booking);
        $date = $request->validate(['week' => 'required|date_format:Y-m-d'])['week'];
        $day = CarbonImmutable::parse($date, Booking::REPORTING_TIMEZONE)->startOfDay();
        $today = CarbonImmutable::now(Booking::REPORTING_TIMEZONE)->startOfDay();
        abort_unless($day->betweenIncluded($today, $today->addDays(30)), 422, 'invalid_week');
        return $this->respond(['data' => $this->service->rescheduleSlots($record, $day)]);
    }

    public function reschedule(Request $request, int $booking): JsonResponse
    {
        $record = $this->manageable($request, $booking);
        $data = $request->validate(['starts_at' => self::UTC_TIMESTAMP, 'expected_start' => self::UTC_TIMESTAMP]);
        $start = CarbonImmutable::parse($data['starts_at']);
        abort_if($start->minute % 15 || $start->second || $start->microsecond, 422, 'slot_unavailable');
        $updated = $this->service->reschedule($request->user(), $record, $start, CarbonImmutable::parse($data['expected_start']));
        return $this->respond(['data' => $updated->only(['id', 'starts_at', 'status'])]);
    }

    public function cancel(Request $request, int $booking): JsonResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:1000', 'expected_start' => self::UTC_TIMESTAMP,
            'expected_penalty' => 'nullable|numeric|decimal:0,2|min:0']);
        return $this->mutate($request, $booking, fn (Booking $record) => $this->service->cancel($record, $request->user()->id,
            'student', $data['reason'], CarbonImmutable::parse($data['expected_start']),
            isset($data['expected_penalty']) ? (string) $data['expected_penalty'] : '0.00'));
    }

    public function dispute(Request $request, int $booking): JsonResponse
    {
        return $this->mutate($request, $booking, fn (Booking $record) => $this->service->dispute($record, 'dispute_unavailable'));
    }

    private function mutate(Request $request, int $booking, callable $operation): JsonResponse
    {
        $student = $this->student($request);
        $updated = DB::transaction(function () use ($request, $booking, $operation, $student) {
            $this->access->lock($student, $student->id);
            return $operation($this->manageable($request, $booking));
        }, 3);
        return $this->respond(['data' => $updated->only(['id', 'status'])]);
    }

    private function manageable(Request $request, int $booking, bool $lock = false): Booking
    {
        $student = $this->student($request);
        $this->access->student($student, $student->id);
        return $student->studentBookings()->where('booked_by_id', $student->id)->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($booking);
    }

    private function student(Request $request): User
    {
        $student = $request->user();
        abort_unless($student->role === 'student' && $student->hasIndependentCredentials(), 403);
        return $student;
    }

    private function bookings(User $student): Builder
    {
        return Booking::where('student_id', $student->id)->with(['lesson:id,title,teacher_id,topic_id,curriculum_lesson_id',
            'lesson.curriculumLesson:id,title', 'lesson.topic:id,name,level',
            'lesson.teacher' => fn ($query) => $query->withTrashed()->select(['id', 'first_name', 'last_name', 'profile_image', 'status', 'deleted_at']),
            'lesson.teacher.teacherProfile:user_id,approval_status']);
    }

    private function summary(Booking $record): array
    {
        $teacher = $record->lesson->teacher;
        $approved = $teacher && !$teacher->trashed() && $teacher->status === 'active' && $teacher->teacherProfile?->approval_status === 'approved';
        return [...$record->only(['id', 'starts_at', 'ends_at', 'status', 'is_trial']),
            'duration' => (int) $record->starts_at->diffInMinutes($record->ends_at),
            'title' => $record->lesson->curriculumLesson?->title ?? $record->lesson->title,
            'teacher' => $teacher ? ['name' => trim($teacher->first_name.' '.$teacher->last_name),
                'profile_id' => $approved ? $teacher->id : null,
                'avatar_url' => $approved && $teacher->hasManagedTeacherAvatar() ? route('teacher-discovery.avatar', $teacher->id) : null] : null];
    }

    private function credits(Booking $record): array
    {
        $price = $record->price_credits;
        $details = match ($record->status) {
            'cancelled' => ['settled' => $record->cancellation_penalty_credits,
                'returned' => bcsub($price, $record->cancellation_penalty_credits, 2)],
            'completed' => ['settled' => $price],
            'no_show' => match ($record->no_show_party) {
                'student' => ['settled' => $price], 'teacher' => ['returned' => $price], default => [],
            },
            default => ['reserved' => $price],
        };
        return ['price' => $price, ...$details];
    }

    private function timezone(User $student): string
    {
        return in_array($student->timezone, timezone_identifiers_list(), true) ? $student->timezone : Booking::REPORTING_TIMEZONE;
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
