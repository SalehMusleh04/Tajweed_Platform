<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TeacherProfile;
use App\Models\Topic;
use App\Models\Lesson;
use App\Models\Booking;
use App\Models\Subscription;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Payout;
use App\Models\RefundRequest;
use App\Services\EarningsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    private EarningsService $earningsService;

    public function __construct(EarningsService $earningsService)
    {
        $this->earningsService = $earningsService;
    }

    public function index()
    {
        $now = now();

        $earnings = $this->earningsService->calculate();

        $users = [
            'total_teachers' => User::where('role', 'teacher')->count(),

            'total_students' => User::activeRoles()->where('role', 'student')->count(),

            'active_students' => User::activeRoles()->where('role', 'student')
                ->where('status', 'active')
                ->count(),

            'suspended_students' => User::activeRoles()->where('role', 'student')
                ->where('status', 'suspended')
                ->count(),
        ];

        $learning = [
            'total_topics' => Topic::count(),

            'total_lessons' => Lesson::count(),

            'approved_lessons' => Lesson::where('status', 'approved')
                ->count(),

            'total_reviews' => Review::count(),

            'average_rating' => round(
                (float) Review::avg('rating'),
                2
            ),
        ];

        $counts = Booking::query()->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');
        $bookings = ['total_bookings' => (int) $counts->sum()];

        foreach (['reserved', 'confirmed', 'awaiting_approval', 'completed', 'cancelled', 'disputed', 'no_show'] as $status) {
            $bookings[$status.'_bookings'] = (int) ($counts[$status] ?? 0);
        }

        $subscriptions = [
            'total_subscriptions' => Subscription::count(),

            'active_subscriptions' => Subscription::where('status', 'active')
                ->where('starts_at', '<=', $now)
                ->where('expires_at', '>', $now)
                ->count(),

            'expired_subscriptions' => Subscription::where(function ($q) use ($now) {
                $q->where('status', 'expired')
                    ->orWhere(function ($q) use ($now) {
                        $q->where('status', 'active')
                            ->where('expires_at', '<=', $now);
                    });
            })->count(),

            'cancelled_subscriptions' => Subscription::where('status', 'cancelled')
                ->count(),
        ];

        $totals = Payment::query()
            ->whereIn('status', ['succeeded', 'refunded'])
            ->whereIn('currency', ['JOD', 'USD'])
            ->select('status')
            ->selectRaw("SUM(CASE WHEN currency = 'USD' THEN ROUND(amount * ?, 3) ELSE amount END) AS total", [Payment::JOD_PER_USD])
            ->groupBy('status')
            ->pluck('total', 'status');

        $financial = [
            'currency' => 'JOD',
            'total_payments' => bcadd((string) ($totals['succeeded'] ?? 0), '0', 3),
            'total_refunds' => bcadd((string) ($totals['refunded'] ?? 0), '0', 3),

            'total_lesson_revenue' => $earnings['total_revenue'],

            'total_teacher_earnings' => $earnings['total_teacher_earnings'],

            'total_platform_earnings' => $earnings['total_platform_earnings'],

            'teacher_rate' => $earnings['teacher_rate'],
            'platform_rate' => $earnings['platform_rate'],
            'earnings_is_complete' => $earnings['is_complete'],

            'unpriced_booking_ids' => $earnings['unpriced_booking_ids'],
        ];

        $requiresAttention = [
            'pending_teachers' => TeacherProfile::where('approval_status', 'pending')
                ->count(),

            'pending_lessons' => Lesson::where('status', 'pending')
                ->count(),

            'disputed_bookings' => $bookings['disputed_bookings'],

            'awaiting_approval_bookings' => $bookings['awaiting_approval_bookings'],
            'pending_payouts' => Schema::hasTable('payouts') ? Payout::where('status', 'pending')->count() : 0,
            'pending_refund_requests' => Schema::hasTable('refund_requests') ? RefundRequest::where('status', 'pending')->count() : 0,
        ];

        return response()->json([
            'data' => [
                'users' => $users,
                'learning' => $learning,
                'bookings' => $bookings,
                'subscriptions' => $subscriptions,
                'financial' => $financial,
                'requires_attention' => $requiresAttention,
            ],
        ], 200);
    }

    public function financial(Request $request)
    {
        $filters = $request->validate(['months' => 'sometimes|required|in:3,6,12']);
        $period = $this->earningsService->calculate(months: (int) ($filters['months'] ?? 12));

        return response()->json(['data' => [
            'currency' => $period['currency'],
            'months' => $period['months'],
            'total_revenue' => $period['total_revenue'],
            'is_complete' => $period['is_complete'],
            'unpriced_booking_ids' => $period['unpriced_booking_ids'],
        ]]);
    }
}
