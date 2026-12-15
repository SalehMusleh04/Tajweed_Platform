<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'rating' => 'sometimes|required|integer|between:1,5',
            'sort' => 'sometimes|required|in:newest,oldest,highest,lowest',
            'page' => 'sometimes|required|integer|min:1',
        ]);
        $teacherId = $request->user()->id;
        $reviews = Review::query()->where('teacher_id', $teacherId)
            ->whereHas('booking', fn (Builder $bookings) => $bookings->forTeacher($teacherId));
        $counts = (clone $reviews)->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')->pluck('total', 'rating');
        $total = (int) $counts->sum();
        $points = $counts->reduce(fn (int $sum, $count, $rating) => $sum + (int) $count * (int) $rating, 0);
        $distribution = array_map(fn (int $rating) => [
            'rating' => $rating,
            'count' => (int) ($counts[$rating] ?? 0),
        ], range(1, 5));

        if (isset($filters['rating'])) {
            $reviews->where('rating', $filters['rating']);
        }
        $sort = $filters['sort'] ?? 'newest';
        if (in_array($sort, ['highest', 'lowest'], true)) {
            $reviews->orderBy('rating', $sort === 'highest' ? 'desc' : 'asc');
        }
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $page = $reviews->with(['reviewer:id,first_name,last_name', 'booking:id,lesson_id', 'booking.lesson:id,title'])
            ->orderBy('id', $direction)
            ->paginate(10, ['id', 'booking_id', 'reviewer_id', 'rating', 'comment', 'created_at'], 'page', $filters['page'] ?? 1);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Review $review) => [
                ...$review->only(['id', 'rating', 'comment', 'created_at']),
                'reviewer' => $review->reviewer?->only(['first_name', 'last_name']),
                'lesson' => $review->booking?->lesson?->title,
            ]),
            'summary' => [
                'total' => $total,
                'average' => $total > 0 ? round($points / $total, 2) : null,
                'distribution' => $distribution,
            ],
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
