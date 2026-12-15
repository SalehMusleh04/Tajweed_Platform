<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Lesson;
use App\Models\User;
use App\Services\BookingAccess;
use App\Services\BookingSchedule;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PaidBookingController extends Controller
{
    public function __construct(private BookingAccess $access, private BookingSchedule $schedule, private BookingService $bookings) {}

    public function review(Request $request)
    {
        return $this->reviewBooking($request, false);
    }

    public function reviewTrial(Request $request)
    {
        return $this->reviewBooking($request, true);
    }

    private function reviewBooking(Request $request, bool $trial)
    {
        $student = $this->student($request);
        $payload = $this->selection($request);
        $teacher = User::where('role', 'teacher')->where('status', 'active')
            ->whereRelation('teacherProfile', 'approval_status', 'approved')->find($payload['teacher_id']);
        abort_unless($teacher, 404, 'teacher_unavailable');
        $lesson = $this->schedule->offerings()->where('teacher_id', $teacher->id)
            ->with(['topic:id,name,level', 'curriculumLesson:id,title'])->find($payload['lesson_id']);
        abort_unless($lesson, 404, 'offer_unavailable');
        if ($trial) {
            abort_unless($lesson->duration_minutes === 30 && $teacher->teacherProfile?->offers_free_trial, 409, 'trial_not_offered');
            $status = $this->schedule->trialStatus($student->id);
            abort_unless($status === 'eligible', 409, $status);
        }
        $starts = CarbonImmutable::parse($payload['starts_at'])->utc();
        abort_unless($this->schedule->covers($lesson, $student->id, $starts), 409, 'slot_unavailable');

        return response()->json(['data' => [
            'teacher' => $this->teacherDetails($teacher), 'lesson_id' => $lesson->id,
            'title' => $lesson->curriculumLesson->title, 'topic' => $lesson->topic->name, 'level' => $lesson->topic->level,
            'starts_at' => $starts->toISOString(), 'ends_at' => $starts->addMinutes($lesson->duration_minutes)->toISOString(),
            'duration' => $lesson->duration_minutes, 'is_trial' => $trial, 'price' => $trial ? '0.00' : $lesson->price_credits,
            'timezone' => $this->timezone($student),
            ...($trial ? ['trial_eligible' => true] : ['credits' => $this->bookings->previewCredits($student->id, $lesson, $starts)]),
            'confirmation_enabled' => $this->hasReceipts(),
            'email_verified' => $student->hasVerifiedEmail(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function confirm(Request $request)
    {
        return $this->confirmBooking($request, false);
    }

    public function confirmTrial(Request $request)
    {
        return $this->confirmBooking($request, true);
    }

    private function confirmBooking(Request $request, bool $trial)
    {
        $student = $this->student($request);
        $payload = $this->selection($request, confirm: true, trial: $trial);
        abort_unless($request->hasSession(), 419);
        abort_unless($this->hasReceipts(), 503, 'confirmation_unavailable');
        abort_unless(Lesson::whereKey($payload['lesson_id'])->where('teacher_id', $payload['teacher_id'])->exists(), 404, 'offer_unavailable');
        $payload['request_id'] = strtolower($payload['request_id']);
        $booking = $this->bookings->reserve($student, $student->id, $payload['lesson_id'],
            CarbonImmutable::parse($payload['starts_at'])->utc(), $payload['subscription_id'] ?? null, $trial, $payload);

        return response()->json(['data' => ['id' => $booking->id, 'status' => $booking->status]],
            $booking->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $booking)
    {
        $student = $this->student($request);
        $record = Booking::where('booked_by_id', $student->id)->where('student_id', $student->id)
            ->with(['lesson:id,teacher_id,title',
                'lesson.teacher' => fn ($query) => $query->withTrashed()->select(['id', 'first_name', 'last_name'])])
            ->findOrFail($booking);
        return response()->json(['data' => [
            'id' => $record->id, 'status' => $record->status, 'price' => $record->price_credits, 'is_trial' => $record->is_trial,
            'teacher' => $this->teacherDetails($record->lesson->teacher), 'title' => $record->lesson->title,
            'starts_at' => $record->starts_at->toISOString(), 'ends_at' => $record->ends_at->toISOString(),
            'duration' => (int) $record->starts_at->diffInMinutes($record->ends_at),
            'timezone' => $this->timezone($student),
        ]])->header('Cache-Control', 'private, no-store');
    }

    private function selection(Request $request, bool $confirm = false, bool $trial = false): array
    {
        $payload = $request->validate([
            'teacher_id' => 'required|integer|min:1', 'lesson_id' => 'required|integer|min:1',
            'starts_at' => 'required|date_format:Y-m-d\TH:i:s.v\Z',
            'student_id' => 'missing', 'trial' => 'missing', 'price_credits' => 'missing', 'credits_available' => 'missing',
            ...($confirm ? ['request_id' => 'required|uuid', 'subscription_id' => $trial ? 'missing' : 'required|integer|min:1',
                'expected_price' => $trial ? 'missing' : 'required|numeric|decimal:0,2|between:0,99999999.99',
                'expected_duration' => $trial ? 'missing' : 'required|integer|in:30,45,60'] : []),
        ]);
        $time = CarbonImmutable::parse($payload['starts_at']);
        abort_if($time->minute % 15 || $time->second || $time->microsecond, 422, 'invalid_selection');

        return $payload;
    }

    private function hasReceipts(): bool
    {
        return Schema::hasColumns('bookings', ['paid_request_id', 'paid_request_fingerprint'])
            && Schema::hasIndex('bookings', 'bookings_paid_request_unique', 'unique');
    }

    private function student(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student', 403);
        abort_if($actor->isMinorStudent(), 403, 'guardian_required');
        return $this->access->student($actor, $actor->id);
    }

    private function timezone(User $student): string
    {
        return in_array($student->timezone, timezone_identifiers_list(), true) ? $student->timezone : Booking::REPORTING_TIMEZONE;
    }

    private function teacherDetails(User $teacher): array
    {
        return ['id' => $teacher->id, 'name' => trim($teacher->first_name.' '.$teacher->last_name),
            'avatar_url' => $teacher->hasManagedTeacherAvatar() ? route('teacher-discovery.avatar', $teacher->id) : null];
    }
}
