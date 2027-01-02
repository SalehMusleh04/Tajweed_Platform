<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Services\BookingAccess;
use App\Services\StripeCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionPurchaseController extends Controller
{
    public function cancel(Request $request, int $subscription, BookingAccess $access, \App\Services\FinancialWorkflowService $financial): JsonResponse
    {
        $student = $this->student($request, $access);
        return $this->privateResponse(['data' => $financial->cancel(\App\Models\Subscription::findOrFail($subscription), $student)->only(['id', 'cancel_at', 'auto_renew'])]);
    }

    public function refundRequest(Request $request, int $payment, BookingAccess $access, \App\Services\FinancialWorkflowService $financial): JsonResponse
    {
        $student = $this->student($request, $access);
        $record = \App\Models\Payment::where('id', $payment)->where('payer_id', $student)->firstOrFail();
        abort_unless(app(\App\Services\PaymentService::class)->refundEligibility($record)['eligible'], 422);
        $request->validate(['reason' => 'nullable|string|max:1000']);
        return $this->privateResponse(['data' => $financial->refundRequest($record->id, $student, $request->reason)->only(['id', 'status', 'reference'])], 201);
    }
    public function plans(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::availableForCheckout()
            ->orderBy('duration_months')->orderBy('price_jod')->orderBy('id')
            ->get(['id', 'name', 'description', 'duration_months', 'credits', 'price_jod'])
            ->map(fn ($plan) => $this->quotedPlan($plan))]);
    }

    private function quotedPlan(SubscriptionPlan $plan): array
    {
        return [...$plan->toArray(), 'checkout_amount' => Payment::usdPrice($plan->price_jod), 'checkout_currency' => 'USD'];
    }

    public function review(Request $request, int $plan, BookingAccess $access, StripeCheckout $stripe): JsonResponse
    {
        $student = $this->student($request, $access);
        $pending = $this->payments($student)->where('status', 'pending')->first();
        $record = $pending && (int) $pending->plan_id === $plan
            ? [
                ...$pending->plan->only(['id', 'name', 'description']),
                'duration_months' => (int) $pending->checkout_months,
                'credits' => $pending->checkout_credits,
                'price_jod' => $pending->amountInJod(),
                'checkout_amount' => $pending->amount,
                'checkout_currency' => $pending->currency,
            ]
            : SubscriptionPlan::availableForCheckout()
                ->findOrFail($plan, ['id', 'name', 'description', 'duration_months', 'credits', 'price_jod']);
        return $this->privateResponse([
            'plan' => is_array($record) ? $record : $this->quotedPlan($record),
            'active_subscription' => $stripe->hasActiveSubscription($student),
            'pending_payment' => $pending?->only(['id', 'plan_id']),
        ]);
    }

    public function checkout(Request $request, BookingAccess $access, StripeCheckout $stripe): JsonResponse
    {
        $student = $this->student($request, $access);
        abort_unless($request->hasSession(), 419);
        $data = $request->validate([
            'plan_id' => 'required|integer|min:1', 'request_id' => 'required|uuid',
            'amount' => 'missing', 'currency' => 'missing', 'price_jod' => 'missing',
            'credits' => 'missing', 'duration_months' => 'missing', 'owner_id' => 'missing',
            'student_id' => 'missing', 'payer_id' => 'missing', 'return_url' => 'missing',
        ]);
        return $this->privateResponse($stripe->start($request->user(), $student, (int) $data['plan_id'],
            strtolower($data['request_id'])), 201);
    }

    public function result(Request $request, int $payment, BookingAccess $access, StripeCheckout $stripe): JsonResponse
    {
        $student = $this->student($request, $access);
        $record = $this->payments($student)->with(['plan:id,name', 'subscription'])->findOrFail($payment);
        $stripe->refreshPending($record);
        $record->refresh()->load(['plan:id,name', 'subscription']);
        $subscription = $record->status === 'succeeded' && (int) $record->subscription?->owner_id === $student
            ? $record->subscription : null;

        return $this->privateResponse([
            'reference' => (string) $record->id,
            'status' => $record->status,
            'plan_id' => $record->plan_id,
            'plan_name' => $record->plan->name,
            'amount' => $record->amount,
            'currency' => $record->currency,
            'duration_months' => (int) $record->checkout_months,
            'credits_added' => $subscription ? $record->checkout_credits : null,
            'total_balance' => $subscription && $subscription->isActive() ? $subscription->credits_available : null,
            'subscription' => $subscription ? [
                ...$subscription->only(['status', 'expires_at', 'credits_total']),
                'is_active' => $subscription->isActive(),
            ] : null,
        ]);
    }

    private function student(Request $request, BookingAccess $access): int
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student', 403);
        $student = $access->student($actor, $actor->id);
        abort_unless($student->hasVerifiedEmail(), 403, 'email_required');
        return $student->id;
    }

    private function payments(int $student)
    {
        return Payment::where('payer_id', $student)->where('checkout_child_id', $student)
            ->where('payment_provider', 'stripe')->where('transaction_reference', 'like', 'stripe-checkout:%');
    }

    private function privateResponse(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'private, no-store');
    }
}
