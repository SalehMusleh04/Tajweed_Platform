<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingSchedule;
use App\Services\LearningProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyLearningController extends Controller
{
    public function overview(Request $request, BookingSchedule $schedule): JsonResponse
    {
        $student = $this->student($request);
        $canBook = $student->isIndependentStudent();
        $canPurchase = $canBook && $student->hasVerifiedEmail();
        $upcoming = $student->studentBookings()->whereIn('status', Booking::UPCOMING_STATUSES)
            ->where('starts_at', '>', now())->orderBy('starts_at')->orderBy('id')
            ->with($this->lessonRelations())->limit(4)
            ->get(['id', 'lesson_id', 'starts_at', 'ends_at', 'status', 'is_trial'])->map(self::lesson(...));

        return $this->respond([
            'first_name' => trim((string) $student->first_name),
            'timezone' => in_array($student->timezone, timezone_identifiers_list(), true)
                ? $student->timezone : Booking::REPORTING_TIMEZONE,
            'next_lesson' => $upcoming->first(), 'upcoming' => $upcoming->skip(1)->values(),
            'can_book' => $canBook, 'can_purchase' => $canPurchase,
            'trial_eligible' => $canBook && $schedule->hasTrialEntitlement($student->id),
            ...($canPurchase ? ['credits' => $this->credits($student)] : []),
        ]);
    }

    public function progress(Request $request, LearningProgress $progress): JsonResponse
    {
        return $this->respond($progress->continuation($this->student($request)->id));
    }

    public function booking(Request $request, int $booking): JsonResponse
    {
        $record = $this->student($request)->studentBookings()->with($this->lessonRelations())
            ->findOrFail($booking, ['id', 'lesson_id', 'starts_at', 'ends_at', 'status', 'is_trial', 'meeting_url']);

        return $this->respond([...self::lesson($record), 'meeting_url' => $record->studentMeetingUrl()]);
    }

    private static function lesson(Booking $booking): array
    {
        $teacher = $booking->lesson->teacher;
        return [
            ...$booking->only(['id', 'starts_at', 'ends_at', 'status', 'is_trial']),
            'title' => $booking->lesson->curriculumLesson?->title ?? $booking->lesson->title,
            'duration' => (int) $booking->starts_at->diffInMinutes($booking->ends_at),
            'teacher' => $teacher ? [
                'name' => trim($teacher->first_name.' '.$teacher->last_name),
                'avatar_url' => !$teacher->trashed() && $teacher->hasManagedTeacherAvatar()
                    ? route('teacher-discovery.avatar', $teacher->id) : null,
            ] : null,
        ];
    }

    private function lessonRelations(): array
    {
        return [
            'lesson:id,title,teacher_id,curriculum_lesson_id',
            'lesson.curriculumLesson:id,title',
            'lesson.teacher' => fn ($query) => $query->withTrashed()->select(['id', 'first_name', 'last_name', 'profile_image', 'deleted_at']),
        ];
    }

    private function credits(User $student): ?array
    {
        $now = now();
        $active = $student->subscriptions()->where('status', 'active')->where('starts_at', '<=', $now)
            ->where('expires_at', '>', $now)->orderByDesc('starts_at')->orderByDesc('id')->first();
        if ($active) return $active->only(['status', 'credits_available', 'credits_reserved', 'expires_at']);

        $expired = $student->subscriptions()->whereIn('status', ['expired', 'active'])
            ->where('expires_at', '<=', $now)->orderByDesc('expires_at')->first(['expires_at']);
        return $expired ? ['status' => 'expired', 'expires_at' => $expired->expires_at] : null;
    }

    private function student(Request $request): User
    {
        $student = $request->user();
        abort_unless($student->role === 'student' && $student->hasIndependentCredentials(), 403);
        return $student;
    }

    private function respond(?array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
