<?php

namespace App\Services;

use App\Models\Payment;

class PaymentService
{
    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    public function refundEligibility(Payment $payment): array
    {
        if ($payment->status !== 'succeeded') {
            return [
                'eligible' => false,
                'reason' => 'Payment is not successful',
            ];
        }

        if (
            !$payment->paid_at
            || $payment->paid_at->gt(now())
            || $payment->paid_at->lt(now()->subHours(48))
        ) {
            return [
                'eligible' => false,
                'reason' => 'Refund period is invalid or has ended',
            ];
        }

        $subscription = $payment->subscription;

        if (!$subscription) {
            return [
                'eligible' => false,
                'reason' => 'Subscription not found',
            ];
        }

        if (!$subscription->isActive()) {
            return [
                'eligible' => false,
                'reason' => 'Subscription is not active',
            ];
        }

        if (
            bccomp($subscription->credits_used, '0', 2) !== 0
        ) {
            return [
                'eligible' => false,
                'reason' => 'Subscription credits have been used',
            ];
        }

        if (
            bccomp($subscription->credits_reserved, '0', 2) !== 0
        ) {
            return [
                'eligible' => false,
                'reason' => 'Subscription has reserved credits',
            ];
        }

        if (
            $subscription->bookings()
                ->where('status', '!=', 'cancelled')
                ->exists()
        ) {
            return [
                'eligible' => false,
                'reason' => 'Subscription has existing bookings',
            ];
        }

        if (
            $subscription->payments()
                ->where('status', 'succeeded')
                ->count() !== 1
        ) {
            return [
                'eligible' => false,
                'reason' => 'Subscription payment history requires review',
            ];
        }

        if (
            $subscription->payments()
                ->whereIn('status', ['pending', 'refunded'])
                ->exists()
        ) {
            return [
                'eligible' => false,
                'reason' => 'Subscription payment history requires review',
            ];
        }

        if (
            !$payment->transaction_reference
            || bccomp($payment->amount, '0', 3) <= 0
        ) {
            return [
                'eligible' => false,
                'reason' => 'Invalid payment details',
            ];
        }

        return [
            'eligible' => true,
            'payment_id' => $payment->id,
            'subscription_id' => $subscription->id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ];
    }
}
