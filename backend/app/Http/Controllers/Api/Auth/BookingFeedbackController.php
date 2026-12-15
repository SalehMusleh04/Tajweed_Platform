<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingFeedbackController extends Controller
{
    public function show(Request $request, string $booking): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['student', 'parent'], true), 403);

        $query = Booking::query()->where('status', 'completed');
        if ($user->role === 'student') {
            $query->where('student_id', $user->id);
        } else {
            abort_unless($user->canManageChildren(), 403);
            $query->whereHas('student', fn (Builder $student) => $student
                ->where('role', 'student')->where('parent_id', $user->id)
                ->whereNull('email')->whereNull('password')->whereNull('child_independent_at'));
        }

        return response()->json(['data' => $query->findOrFail($booking, ['id', 'teacher_feedback'])
            ->only(['id', 'teacher_feedback'])]);
    }
}
