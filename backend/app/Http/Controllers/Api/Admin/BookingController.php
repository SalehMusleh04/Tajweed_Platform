<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Booking\CancelBookingRequest;
use App\Http\Requests\Api\Admin\Booking\IndexBookingRequest;
use App\Http\Requests\Api\Admin\Booking\ResolveDisputeRequest;
use App\Models\Booking;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;


class BookingController extends Controller
{
    private BookingService $bookingService;
  public function __construct(BookingService $bookingService)
{
    $this->bookingService = $bookingService;
}
     public function index(IndexBookingRequest $request)
    {
        $query = Booking::with([
            'student:id,first_name,last_name',
            'bookedBy:id,first_name,last_name',
            'lesson:id,title,teacher_id',
            'lesson.teacher:id,first_name,last_name',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->student_id);
        }

        if ($request->filled('teacher_id')) {
            $query->whereHas('lesson', function ($q) use ($request) {
                $q->where('teacher_id', $request->teacher_id);
            });
        }

        if ($request->filled('date')) {
            $day = CarbonImmutable::parse($request->date, Booking::REPORTING_TIMEZONE);
            $query->startingBetween($day, $day->addDay());
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->whereHas('student', function ($student) use ($search) {
                    $student->where(function ($name) use ($search) {
                        $name->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
                })->orWhereHas('lesson', function ($lesson) use ($search) {
                    $lesson->where('title', 'like', "%{$search}%");
                });
            });
        }

        $bookings = $query
            ->orderBy('starts_at', 'desc')
            ->get();

        return response()->json([
            'data' => $bookings,
        ], 200);
    }

    public function calendar(Request $request)
    {
        $filters = $request->validate(['month' => 'required|date_format:Y-m']);
        $start = CarbonImmutable::createFromFormat('!Y-m', $filters['month'], Booking::REPORTING_TIMEZONE);
        $end = $start->addMonth();
        $cases = [];
        $bindings = [];

        // Convert each local midnight separately to handle historical offset changes.
        for ($day = $start; $day < $end; $day = $day->addDay()) {
            $cases[] = 'WHEN starts_at < ? THEN ?';
            $bindings[] = $day->addDay()->utc()->toDateTimeString();
            $bindings[] = $day->toDateString();
        }

        $dates = Booking::query()->startingBetween($start, $end)
            ->selectRaw('CASE '.implode(' ', $cases).' END as booking_day, COUNT(*) as total', $bindings)
            ->groupBy('booking_day')->pluck('total', 'booking_day');

        return response()->json(['data' => [
            'month' => $filters['month'],
            'counts' => (object) $dates->map(fn ($count) => (int) $count)->all(),
        ]]);
    }

    public function show(Booking $booking)
    {
        $booking->load([
            'student:id,first_name,last_name',
            'bookedBy:id,first_name,last_name',
            'lesson',
            'lesson.teacher:id,first_name,last_name',
            'lesson.topic:id,name,level',
            'subscription',
            'cancelledBy:id,first_name,last_name',
            'review',
        ]);

        return response()->json([
            'data' => $booking,
        ], 200);
    }

      public function cancel(
    CancelBookingRequest $request,
    Booking $booking
) {
    $booking = $this->bookingService->cancel(
        $booking,
        $request->user()->id,
        $request->responsible_party,
        $request->reason
    );

    return response()->json([
        'message' => 'Booking cancelled successfully',
        'data' => $booking,
    ], 200);
}

    public function complete(Booking $booking)
{
    $booking = $this->bookingService->complete($booking);

    return response()->json([
        'message' => 'Booking completed successfully',
        'data' => $booking,
    ], 200);
}

    public function noShow(Request $request, Booking $booking)
{
    $validated = $request->validate([
        'party' => 'required|in:student,teacher',
    ]);

    $booking = $this->bookingService->noShow(
        $booking,
        $validated['party']
    );

    return response()->json([
        'message' => 'Booking marked as no-show',
        'data' => $booking,
    ], 200);
}

    public function resolveDispute(
    ResolveDisputeRequest $request,
    Booking $booking
) {
    $booking = $this->bookingService->resolveDispute(
        $booking,
        $request->user()->id,
        $request->decision,
        $request->reason
    );

    return response()->json([
        'message' => 'Dispute resolved successfully',
        'data' => $booking,
    ], 200);
}

 

}
