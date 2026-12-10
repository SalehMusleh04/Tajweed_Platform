<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public function isLateCancellation(Booking $booking): bool
    {
        return $booking->starts_at->lt(now()->addHours(6));
    }

    public function cancel(
        Booking $booking,
        int $adminId,
        string $responsibleParty,
        string $reason
    ): Booking {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) use (
                $adminId,
                $responsibleParty,
                $reason
            ) {
                abort_unless(
                    in_array($booking->status, [
                        'reserved',
                        'confirmed',
                    ], true),
                    409,
                    'Booking cannot be cancelled'
                );

                abort_if(
                    $booking->starts_at->lte(now()),
                    409,
                    'Booking has already started'
                );

                $consume = $responsibleParty === 'student'
                    && $this->isLateCancellation($booking);

                $this->settleCredits(
                    $booking,
                    $subscription,
                    $consume
                );

                $booking->status = 'cancelled';
                $booking->cancelled_at = now();
                $booking->cancelled_by_id = $adminId;
                $booking->cancellation_reason = $reason;

                $booking->cancellation_penalty_credits =
                    $consume ? $booking->price_credits : '0.00';

                $booking->save();

                return $booking;
            }
        );
    }

    public function complete(Booking $booking): Booking
    {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) {
                abort_unless(
                    $booking->status === 'awaiting_approval',
                    409,
                    'Booking is not awaiting approval'
                );

                abort_if(
                    $booking->ends_at->gt(now())
                    || !$booking->teacher_confirmed_at,
                    409,
                    'Lesson completion has not been confirmed'
                );

                abort_if(
                    $booking->teacher_confirmed_at
                        ->gt(now()->subHours(24)),
                    409,
                    'Dispute period has not ended'
                );

                $this->settleCredits(
                    $booking,
                    $subscription,
                    true
                );

                $booking->status = 'completed';
                $booking->completed_at = now();
                $booking->save();

                return $booking;
            }
        );
    }

    public function markFinished(Booking $booking): Booking
    {
        return $this->withLockedBooking($booking, function (Booking $booking) {
            abort_unless($booking->status === 'confirmed' && $booking->ends_at->lte(now()), 409, 'Booking cannot be marked finished.');

            $booking->status = 'awaiting_approval';
            $booking->teacher_confirmed_at = now();
            $booking->save();

            return $booking;
        });
    }

    public function updateMeetingUrl(Booking $booking, string $url): Booking
    {
        return $this->withLockedBooking($booking, function (Booking $booking) use ($url) {
            abort_unless($booking->status === 'confirmed' && $booking->ends_at->gt(now()), 409, 'Meeting link cannot be edited.');

            $booking->meeting_url = $url;
            $booking->save();

            return $booking;
        });
    }

    public function noShow(
        Booking $booking,
        string $party
    ): Booking {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) use ($party) {
                abort_unless(
                    $booking->status === 'confirmed',
                    409,
                    'Booking cannot be marked as no-show'
                );

                abort_unless(
                    in_array($party, ['student', 'teacher'], true),
                    422,
                    'Invalid no-show party'
                );

                abort_if(
                    now()->lt(
                        $booking->starts_at->copy()->addMinutes(15)
                    ),
                    409,
                    'Waiting period has not ended'
                );

                $this->settleCredits(
                    $booking,
                    $subscription,
                    $party === 'student'
                );

                $booking->status = 'no_show';
                $booking->no_show_party = $party;
                $booking->save();

                return $booking;
            }
        );
    }

    public function resolveDispute(
        Booking $booking,
        int $adminId,
        string $decision,
        string $reason
    ): Booking {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) use (
                $adminId,
                $decision,
                $reason
            ) {
                abort_unless(
                    $booking->status === 'disputed',
                    409,
                    'Booking is not disputed'
                );

                abort_unless(
                    in_array($decision, ['complete', 'cancel'], true),
                    422,
                    'Invalid dispute decision'
                );

                abort_if(
                    $booking->ends_at->gt(now()),
                    409,
                    'Lesson has not ended'
                );

                $consume = $decision === 'complete';

                $this->settleCredits(
                    $booking,
                    $subscription,
                    $consume
                );

                if ($consume) {
                    $booking->status = 'completed';
                    $booking->completed_at = now();
                } else {
                    $booking->status = 'cancelled';
                    $booking->cancelled_at = now();
                    $booking->cancelled_by_id = $adminId;
                    $booking->cancellation_reason = $reason;
                    $booking->cancellation_penalty_credits = '0.00';
                }

                $booking->save();

                return $booking;
            }
        );
    }

    private function settleCredits(
        Booking $booking,
        ?Subscription $subscription,
        bool $consume
    ): void {
        $price = $booking->price_credits;

        abort_if(
            bccomp($price, '0', 2) < 0,
            409,
            'Invalid booking price'
        );

        if ($booking->is_trial) {
            abort_unless(
                bccomp($price, '0', 2) === 0,
                409,
                'Invalid trial booking price'
            );

            return;
        }

        abort_if(
            !$subscription,
            409,
            'Booking subscription is missing'
        );

        abort_if(
            bccomp($subscription->credits_reserved, $price, 2) < 0,
            409,
            'Insufficient reserved credits'
        );

        $subscription->credits_reserved = bcsub(
            $subscription->credits_reserved,
            $price,
            2
        );

        if ($consume) {
            $subscription->credits_used = bcadd(
                $subscription->credits_used,
                $price,
                2
            );
        }

        $subscription->save();
    }

    private function withLockedBooking(
        Booking $booking,
        callable $callback
    ): Booking {
        return DB::transaction(function () use (
            $booking,
            $callback
        ) {
            $subscription = null;

            if ($booking->subscription_id !== null) {
                $subscription = Subscription::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->subscription_id);
            }

            $lockedBooking = Booking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            abort_if(
                $lockedBooking->subscription_id
                    !== $booking->subscription_id,
                409,
                'Booking subscription has changed'
            );

            return $callback($lockedBooking, $subscription);
        }, 3);
    }
}
