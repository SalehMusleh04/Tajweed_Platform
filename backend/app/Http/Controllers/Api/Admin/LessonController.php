<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Lesson\RejectLessonRequest;
use App\Models\Lesson;
use App\Models\Topic;
use Illuminate\Http\Request;

class LessonController extends Controller
{
     public function index(Request $request)
{
    $request->validate([
        'status' => 'sometimes|required|in:pending,approved,rejected',
    ]);

    $query = Lesson::with('topic', 'teacher', 'curriculumLesson');

    if ($request->filled('status')) {
        $query->where('status', $request->status);
    }

    $lessons = $query->orderByDesc('id')->get();

    return response()->json([
        'data' => $lessons,
    ], 200);
}

public function show(Lesson $lesson){
     $lesson->load('topic', 'teacher', 'curriculumLesson');

    return response()->json([
        'data' => $lesson,
    ],200);
}

public function approve(Lesson $lesson)
{
    if ($lesson->status !== 'pending') {
        return response()->json([
            'message' => 'Only pending lessons can be approved'
        ], 409);
    }

    $lesson->status = 'approved';
    $lesson->rejection_reason = null;
    $lesson->save();

    return response()->json([
        'message' => 'Lesson approved successfully',
        'data' => $lesson
    ], 200);
}

public function reject(
    Request $request,
    Lesson $lesson
) {

    $validated = $request->validate([
        'rejection_reason' => 'required|string|max:1000',
    ]);

    if ($lesson->status !== 'pending') {
        return response()->json([
            'message' => 'Only pending lessons can be rejected'
        ], 409);
    }

    $lesson->status = 'rejected';
    $lesson->rejection_reason = $validated['rejection_reason'];
    $lesson->save();

    return response()->json([
        'message' => 'Lesson rejected successfully',
        'data' => $lesson
    ], 200);
}

}
