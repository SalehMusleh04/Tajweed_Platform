<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Review\IndexReviewRequest;
use App\Models\Review;

class ReviewController extends Controller
{
    public function index(IndexReviewRequest $request)
    {
        $query = Review::with([
            'reviewer:id,first_name,last_name',
            'teacher:id,first_name,last_name',
            'booking:id,lesson_id',
            'booking.lesson:id,title',
        ]);

        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', $request->teacher_id);
        }

        if ($request->filled('reviewer_id')) {
            $query->where('reviewer_id', $request->reviewer_id);
        }

        if ($request->filled('rating')) {
            $query->where('rating', $request->rating);
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {

                $q->where('comment', 'like', "%{$search}%")

                    ->orWhereHas('reviewer', function ($q) use ($search) {
                        $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    })

                    ->orWhereHas('teacher', function ($q) use ($search) {
                        $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
            });
        }

        $reviews = $query
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $reviews,
        ], 200);
    }

    public function show(Review $review)
    {
        $review->load([
            'reviewer:id,first_name,last_name',
            'teacher:id,first_name,last_name',
            'booking',
            'booking.lesson:id,title',
        ]);

        return response()->json([
            'data' => $review,
        ], 200);
    }

    public function destroy(Review $review)
    {
        $review->delete();

        return response()->noContent();
    }
}
