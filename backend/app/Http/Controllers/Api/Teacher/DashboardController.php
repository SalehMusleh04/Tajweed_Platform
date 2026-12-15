<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\EarningsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private const BOOKING_STATUSES = [
        'reserved', 'confirmed', 'awaiting_approval', 'completed', 'cancelled', 'disputed', 'no_show',
    ];

    public function __construct(private EarningsService $earningsService) {}

    public function me(Request $request): JsonResponse
    {
        $teacher = $request->user();

        return response()->json(['data' => [
            ...$teacher->only(['id', 'first_name', 'last_name', 'email', 'role']),
            'approval_status' => $teacher->teacherProfile?->approval_status ?? 'draft',
            'profile_image' => $teacher->teacherAvatarUrl(),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user();
        $bookings = $this->bookings($teacher);
        $profile = $teacher->teacherProfile;
        $earnings = $this->earningsService->calculate($teacher->id);
        $counts = (clone $bookings)->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        $statuses = ['total_bookings' => (int) $counts->sum()];
        foreach (self::BOOKING_STATUSES as $status) {
            $statuses[$status.'_bookings'] = (int) ($counts[$status] ?? 0);
        }

        return response()->json(['data' => [
            'statistics' => [
                'total_lessons' => $teacher->lessons()->count(),
                'total_students' => (clone $bookings)->distinct()->count('student_id'),
                'upcoming_bookings' => $bookings->whereIn('status', ['reserved', 'confirmed'])
                    ->where('starts_at', '>=', CarbonImmutable::now('UTC'))->count(),
                'total_teacher_earnings' => $earnings['total_teacher_earnings'],
                'currency' => $earnings['currency'],
                'earnings_is_complete' => $earnings['is_complete'],
            ],
            'bookings' => $statuses,
            'approval' => [
                'status' => $profile?->approval_status ?? 'draft',
                'rejection_reason' => $profile?->approval_status === 'rejected' ? $profile->rejection_reason : null,
            ],
        ]]);
    }

    public function financial(Request $request): JsonResponse
    {
        $filters = $request->validate(['months' => 'sometimes|required|in:3,6,12']);
        $period = $this->earningsService->calculate($request->user()->id, (int) ($filters['months'] ?? 12));

        return response()->json(['data' => [
            'currency' => $period['currency'],
            'total_teacher_earnings' => $period['total_teacher_earnings'],
            'is_complete' => $period['is_complete'],
            'months' => array_map(fn (array $row) => [
                'month' => $row['month'],
                'teacher_earnings' => $row['teacher_earnings'],
            ], $period['months']),
        ]]);
    }

    public function calendar(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'month' => 'required_without:date|prohibits:date|date_format:Y-m',
            'date' => 'required_without:month|prohibits:month|date_format:Y-m-d',
            'page' => 'sometimes|required|prohibits:month|integer|min:1',
        ]);
        $bookings = $this->bookings($request->user());

        if (isset($filters['date'])) {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $filters['date'], Booking::REPORTING_TIMEZONE);
            $page = $bookings->startingBetween($day, $day->addDay())
                ->with(['student:id,first_name,last_name', 'lesson:id,title'])
                ->orderBy('starts_at')->orderBy('id')
                ->paginate(15, ['id', 'lesson_id', 'student_id', 'starts_at', 'ends_at', 'status'], 'page', $filters['page'] ?? 1);

            return response()->json([
                'data' => $page->getCollection()->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'lesson' => $booking->lesson->title,
                    'student' => $booking->student?->only(['first_name', 'last_name']),
                    'starts_at' => $booking->starts_at->toISOString(),
                    'ends_at' => $booking->ends_at->toISOString(),
                    'status' => $booking->status,
                ]),
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'total' => $page->total(),
                ],
            ]);
        }

        $start = CarbonImmutable::createFromFormat('!Y-m', $filters['month'], Booking::REPORTING_TIMEZONE);
        $counts = [];
        foreach ($bookings->startingBetween($start, $start->addMonth())->select('starts_at')->cursor() as $booking) {
            $date = $booking->starts_at->setTimezone(Booking::REPORTING_TIMEZONE)->toDateString();
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }
        ksort($counts);

        return response()->json(['data' => ['month' => $filters['month'], 'counts' => (object) $counts]]);
    }

    private function bookings(User $teacher): Builder
    {
        return Booking::query()->whereHas('lesson', fn (Builder $query) => $query->where('teacher_id', $teacher->id));
    }
}
