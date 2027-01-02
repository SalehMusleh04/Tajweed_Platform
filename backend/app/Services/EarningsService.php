<?php

namespace App\Services;

use App\Models\Booking;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class EarningsService
{
    private const TEACHER_RATE = '0.90';
    private const PLATFORM_RATE = '0.10';

    public function calculate(?int $teacherId = null, ?int $months = null): array
    {
        $monthly = [];
        $start = $end = null;
        if ($months !== null) {
            // Reporting uses the eligible booking's scheduled start in Asia/Amman.
            $end = CarbonImmutable::now(Booking::REPORTING_TIMEZONE)->startOfMonth()->addMonth();
            $start = $end->subMonths($months);
            for ($month = $start; $month < $end; $month = $month->addMonth()) {
                $key = $month->format('Y-m');
                $monthly[$key] = ['month' => $key, 'revenue' => '0.000', 'teacher_earnings' => '0.000'];
            }
        }

        $bookings = $this->eligibleBookings($teacherId);
        if ($start !== null) {
            $bookings->startingBetween($start, $end);
        }

        $teachers = [];
        $unpricedBookings = [];

        $totalRevenue = '0.000';
        $totalTeacherEarnings = '0.000';
        $totalPlatformEarnings = '0.000';

        foreach ($bookings->lazyById() as $booking) {

            $teacher = $booking->lesson?->teacher;

            $amounts = $this->bookingAmounts($booking);

            if (!$amounts) {
                $unpricedBookings[] = $booking->id;
                continue;
            }

            $bookingValue = $amounts['revenue'];
            $teacherEarnings = $amounts['teacher_earnings'];
            $platformEarnings = $amounts['platform_earnings'];

            if ($months !== null) {
                $key = $booking->starts_at->copy()->setTimezone(Booking::REPORTING_TIMEZONE)->format('Y-m');
                $monthly[$key]['revenue'] = bcadd($monthly[$key]['revenue'], $bookingValue, 3);
                $monthly[$key]['teacher_earnings'] = bcadd($monthly[$key]['teacher_earnings'], $teacherEarnings, 3);
            }

            if (!isset($teachers[$teacher->id])) {
                $teachers[$teacher->id] = [
                    'teacher_id' => $teacher->id,
                    'first_name' => $teacher->first_name,
                    'last_name' => $teacher->last_name,
                    'bookings_count' => 0,
                    'total_revenue' => '0.000',
                    'teacher_earnings' => '0.000',
                    'platform_earnings' => '0.000',
                ];
            }

            $teachers[$teacher->id]['bookings_count']++;

            $teachers[$teacher->id]['total_revenue'] = bcadd(
                $teachers[$teacher->id]['total_revenue'],
                $bookingValue,
                3
            );

            $teachers[$teacher->id]['teacher_earnings'] = bcadd(
                $teachers[$teacher->id]['teacher_earnings'],
                $teacherEarnings,
                3
            );

            $teachers[$teacher->id]['platform_earnings'] = bcadd(
                $teachers[$teacher->id]['platform_earnings'],
                $platformEarnings,
                3
            );

            $totalRevenue = bcadd(
                $totalRevenue,
                $bookingValue,
                3
            );

            $totalTeacherEarnings = bcadd(
                $totalTeacherEarnings,
                $teacherEarnings,
                3
            );

            $totalPlatformEarnings = bcadd(
                $totalPlatformEarnings,
                $platformEarnings,
                3
            );
        }

        return [
            'currency' => 'JOD',
            'teacher_rate' => self::TEACHER_RATE,
            'platform_rate' => self::PLATFORM_RATE,
            'total_revenue' => $totalRevenue,
            'total_teacher_earnings' => $totalTeacherEarnings,
            'total_platform_earnings' => $totalPlatformEarnings,
            'is_complete' => empty($unpricedBookings),
            'unpriced_booking_ids' => $unpricedBookings,
            'teachers' => array_values($teachers),
            ...($months === null ? [] : ['months' => array_values($monthly)]),
        ];
    }

    public function teacherBookings(int $teacherId, ?CarbonImmutable $from, ?CarbonImmutable $until, int $page): LengthAwarePaginator
    {
        $query = $this->eligibleBookings($teacherId);
        if ($from !== null) {
            $query->where('starts_at', '>=', $from->utc());
        }
        if ($until !== null) {
            $query->where('starts_at', '<', $until->utc());
        }

        return $query->orderByDesc('id')->paginate(10, ['*'], 'page', $page)
            ->through(fn (Booking $booking) => [
                ...$booking->only(['id', 'status', 'starts_at', 'ends_at']),
                'lesson' => $booking->lesson?->title,
                'amounts' => $this->bookingAmounts($booking),
            ]);
    }

    private function bookingAmounts(Booking $booking): ?array
    {
        $revenue = $this->calculateBookingValue($booking);
        if (!$booking->lesson?->teacher || $revenue === null) {
            return null;
        }
        $teacherEarnings = $this->roundMoney(bcmul($revenue, self::TEACHER_RATE, 5));

        return [
            'revenue' => $revenue,
            'teacher_earnings' => $teacherEarnings,
            'platform_earnings' => bcsub($revenue, $teacherEarnings, 3),
        ];
    }

    private function eligibleBookings(?int $teacherId): Builder
    {
        $query = Booking::with([
            'lesson.teacher',
            'subscription.payments',
        ])
            ->where('is_trial', false)
            ->where(function ($q) {

                $q->where('status', 'completed')

                    ->orWhere(function ($q) {
                        $q->where('status', 'cancelled')
                            ->where(
                                'cancellation_penalty_credits',
                                '>',
                                0
                            );
                    })

                    ->orWhere(function ($q) {
                        $q->where('status', 'no_show')
                            ->where('no_show_party', 'student');
                    });
            });

        if ($teacherId !== null) {
            $query->forTeacher($teacherId);
        }

        return $query;
    }

    private function calculateBookingValue(
        Booking $booking
    ): ?string {

        $subscription = $booking->subscription;

        if (!$subscription) {
            return null;
        }

        if (bccomp($subscription->credits_total, '0', 2) <= 0) {
            return null;
        }

        $payments = $subscription->payments
            ->where('status', 'succeeded');

        if (
            $payments->count() !== 1
            || $subscription->payments->contains('status', 'refunded')
            || $subscription->payments->contains('status', 'pending')
        ) {
            return null;
        }

        $payment = $payments->first();

        if (
            !in_array($payment->currency, ['JOD', 'USD'], true)
            || bccomp($payment->amount, '0', 3) <= 0
        ) {
            return null;
        }

        $credits = $booking->status === 'cancelled'
            ? $booking->cancellation_penalty_credits
            : $booking->price_credits;

        if (bccomp($credits, '0', 2) < 0) {
            return null;
        }

        $amount = bcmul(
            $payment->amountInJod(),
            $credits,
            5
        );

        $bookingValue = bcdiv(
            $amount,
            $subscription->credits_total,
            4
        );

        return $this->roundMoney($bookingValue);
    }

    private function roundMoney(string $amount): string
    {
        return bcadd($amount, '0.0005', 3);
    }
}
