<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingFeedbackController extends Controller
{
    public function show(Request $request, string $booking): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403);

        $query = Booking::query()->where('status', 'completed');
        $query->where('student_id', $user->id);

        return response()->json(['data' => $query->findOrFail($booking, ['id', 'teacher_feedback'])
            ->only(['id', 'teacher_feedback'])]);
    }
}
