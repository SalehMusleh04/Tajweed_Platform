<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\LearningProgress;
use Illuminate\Http\Request;

class AccountDashboardController extends Controller
{
    public function __invoke(Request $request, LearningProgress $progress)
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student', 403);
        $profile = $actor;
        $students = collect([$profile]);

        $stats = $students->map(function (User $student) use ($progress, $actor) {
            $upcoming = $student->studentBookings()->where('starts_at', '>', now())
                ->whereIn('status', ['confirmed'])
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
            if ($actor->isIndependentStudent()) {
                $activeSubscriptions = $student->subscriptions()->where('status', 'active')
                    ->where('starts_at', '<=', now())->where('expires_at', '>', now());
                $result['active_subscriptions'] = (clone $activeSubscriptions)->count();
                $currentSubscription = (clone $activeSubscriptions)->orderByDesc('starts_at')->orderByDesc('id')->first();
                $result['credits_available'] = $currentSubscription?->credits_available ?? '0.00';
            }
            return $result;
        })->values();

        $notifications = $profile->notifications();
        if ($profile->isMinorStudent() && !$profile->isIndependentStudent()) {
            $notifications->whereIn('type', \App\Services\WorkflowNotifications::educationalEvents());
        }

        return response()->json(['data' => [
            'students' => $stats,
            'notifications' => $notifications->limit(5)->get()->map(fn ($notice) => [
                'id' => $notice->id, 'title' => $notice->data['title'], 'created_at' => $notice->created_at,
            ]),
        ]])->header('Cache-Control', 'private, no-store');
    }
}
