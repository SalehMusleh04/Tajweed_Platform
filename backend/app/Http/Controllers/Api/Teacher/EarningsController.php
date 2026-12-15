<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\EarningsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class EarningsController extends Controller
{
    public function __construct(private EarningsService $earningsService) {}

    public function index(Request $request): JsonResponse
    {
        $teacherId = $request->user()->id;
        $totals = $this->earningsService->calculate($teacherId);
        $month = $this->earningsService->calculate($teacherId, months: 1);

        return response()->json(['data' => [
            ...Arr::only($totals, [
                'currency', 'teacher_rate', 'platform_rate', 'total_revenue',
                'total_teacher_earnings', 'total_platform_earnings', 'is_complete',
            ]),
            'current_month' => [
                'month' => $month['months'][0]['month'],
                'teacher_earnings' => $month['total_teacher_earnings'],
                'is_complete' => $month['is_complete'],
            ],
        ]]);
    }

    public function bookings(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'date_from' => 'sometimes|required|date_format:Y-m-d',
            'date_to' => ['sometimes', 'required', 'date_format:Y-m-d',
                ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'page' => 'sometimes|required|integer|min:1',
        ], ['date_to.after_or_equal' => 'تاريخ النهاية يسبق البداية.']);

        $from = isset($filters['date_from'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_from'], Booking::REPORTING_TIMEZONE) : null;
        $until = isset($filters['date_to'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_to'], Booking::REPORTING_TIMEZONE)->addDay() : null;
        $page = $this->earningsService->teacherBookings($request->user()->id, $from, $until, $filters['page'] ?? 1);

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
