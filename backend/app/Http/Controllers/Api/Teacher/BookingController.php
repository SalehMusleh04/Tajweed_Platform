<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    private const FIELDS = ['id', 'lesson_id', 'student_id', 'status', 'starts_at', 'ends_at'];
    private const RELATIONS = ['lesson:id,title', 'student:id,first_name,last_name'];

    public function __construct(private BookingService $bookingService) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => 'sometimes|required|integer|min:1',
            'status' => 'sometimes|required|in:reserved,confirmed,awaiting_approval,completed,cancelled,disputed,no_show',
            'date' => 'sometimes|required|date_format:Y-m-d',
            'search' => 'sometimes|required|string|max:255',
        ]);

        $query = $this->ownedBookings($request)->with(self::RELATIONS);
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['date'])) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], Booking::REPORTING_TIMEZONE);
            $query->startingBetween($day, $day->addDay());
        }
        if (isset($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn (Builder $query) => $query
                ->whereHas('student', fn (Builder $student) => $student
                    ->whereLike('first_name', "%{$term}%")
                    ->orWhereLike('last_name', "%{$term}%"))
                ->orWhereHas('lesson', fn (Builder $lesson) => $lesson->whereLike('title', "%{$term}%")));
        }
        $page = $query->orderByDesc('id')
            ->paginate(10, self::FIELDS, 'page', $filters['page'] ?? 1);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Booking $booking) => $this->summary($booking)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, string $booking): JsonResponse
    {
        return $this->detail($this->ownedBookings($request)->findOrFail($booking));
    }

    public function cancel(Request $request, string $booking): JsonResponse
    {
        $record = $this->ownedBookings($request)->findOrFail($booking);
        $fields = $request->validate(['reason' => 'required|string|max:1000', 'responsible_party' => 'prohibited']);
        return $this->detail($this->bookingService->cancel($record, $request->user()->id, 'teacher', $fields['reason']));
    }

    public function confirm(Request $request, string $booking): JsonResponse
    {
        return $this->detail($this->bookingService->confirm($this->ownedBookings($request)->findOrFail($booking)));
    }

    public function meeting(Request $request, string $booking): JsonResponse
    {
        $record = $this->ownedBookings($request)->findOrFail($booking);
        $fields = $request->validate(['meeting_url' => 'required|string|max:500|url:http,https']);
        return $this->detail($this->bookingService->updateMeetingUrl($record, $fields['meeting_url']));
    }

    public function finish(Request $request, string $booking): JsonResponse
    {
        return $this->detail($this->bookingService->markFinished($this->ownedBookings($request)->findOrFail($booking)));
    }

    public function noShow(Request $request, string $booking): JsonResponse
    {
        $record = $this->ownedBookings($request)->findOrFail($booking);
        $request->validate(['party' => 'prohibited']);

        return $this->detail($this->bookingService->noShow($record, 'student'));
    }

    private function ownedBookings(Request $request): Builder
    {
        return Booking::query()->whereHas('lesson', fn (Builder $lesson) =>
            $lesson->where('teacher_id', $request->user()->id));
    }

    private function summary(Booking $booking): array
    {
        return [
            ...$booking->only(['id', 'status', 'starts_at', 'ends_at']),
            'lesson' => $booking->lesson->title,
            'student' => $booking->student?->only(['first_name', 'last_name']),
        ];
    }

    private function detail(Booking $booking): JsonResponse
    {
        $now = now();
        $confirmed = $booking->status === 'confirmed';

        return response()->json(['data' => [
            ...$this->summary($booking->load(self::RELATIONS)),
            ...$booking->only(['meeting_url', 'teacher_confirmed_at', 'cancellation_reason', 'no_show_party']),
            'actions' => [
                'confirm' => $booking->status === 'reserved' && $booking->starts_at->gt($now),
                'cancel' => in_array($booking->status, ['reserved', 'confirmed'], true) && $booking->starts_at->gt($now),
                'meeting' => $confirmed && $booking->ends_at->gt($now),
                'finish' => $confirmed && $booking->ends_at->lte($now),
                'no_show' => $confirmed && $booking->starts_at->copy()->addMinutes(15)->lte($now),
            ],
        ]]);
    }
}
