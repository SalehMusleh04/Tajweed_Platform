<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\LearningProgress;
use App\Services\WorkflowNotifications;
use Illuminate\Http\Request;

class AccountDashboardController extends Controller
{
    public function __invoke(Request $request, LearningProgress $progress)
    {
        $actor = $request->user();
        $child = $request->attributes->get('effective_child');
        abort_unless($child || in_array($actor->role, ['parent', 'student'], true), 403);
        $profile = $child ?? $actor;
        $parentMode = !$child && $actor->role === 'parent';
        $children = $parentMode && $actor->canManageChildren()
            ? $actor->children()->get()->filter(fn (User $user) => $user->isManagedChild())->values()
            : collect();
        $students = $parentMode ? $children->where('status', 'active') : collect([$profile]);

        $stats = $students->map(function (User $student) use ($progress, $parentMode, $actor) {
            $upcoming = $student->studentBookings()->where('starts_at', '>', now())
                ->whereIn('status', $parentMode ? ['reserved', 'confirmed'] : ['confirmed'])
                ->with('lesson:id,title,teacher_id,duration_minutes', 'lesson.teacher:id,first_name,last_name')
                ->orderBy('starts_at')->limit(5)->get();
            $overview = $progress->overview($student->id);
            $result = [
                'student' => $student->only(['id', 'first_name', 'last_name']),
                'completed' => $overview['completed_lessons'],
                'mastery' => $overview['mastery'],
                'recommendations' => $progress->finalized($student->id)->whereNotNull('recommendations')
                    ->limit(3)->get()->map(fn ($report) => [
                        'id' => $report->id, 'title' => $report->booking->lesson->title,
                        'recommendations' => $report->recommendations,
                    ]),
                'upcoming' => $upcoming->map(fn (Booking $booking) => [
                    ...$booking->only(['id', 'starts_at', 'ends_at', 'status']),
                    'title' => $booking->lesson->title,
                    'teacher' => $booking->lesson->teacher?->only(['first_name', 'last_name']),
                    'duration_minutes' => $booking->lesson->duration_minutes,
                ]),
            ];
            if ($parentMode || ($actor->role === 'student' && !$actor->isMinorStudent())) {
                $result['active_subscriptions'] = $student->subscriptions()->where('status', 'active')
                    ->where('starts_at', '<=', now())->where('expires_at', '>', now())->count();
            }
            return $result;
        })->values();

        $notifications = $profile->notifications();
        if ($child || $profile->isMinorStudent()) {
            $notifications->whereIn('type', WorkflowNotifications::educationalEvents());
        }

        return response()->json(['data' => [
            'students' => $stats,
            'managed_children' => $parentMode ? $children->count() : null,
            'verification_status' => $parentMode ? $actor->verification_status : null,
            'notifications' => $notifications->limit(5)->get()->map(fn ($notice) => [
                'id' => $notice->id, 'title' => $notice->data['title'], 'created_at' => $notice->created_at,
            ]),
        ]])->header('Cache-Control', 'private, no-store');
    }
}
