<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\BookingAccess;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentFinanceController extends Controller
{
    public function __construct(private BookingAccess $access) {}

    public function subscriptions(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $base = Subscription::where('owner_id', $student)->with(['plan:id,name', 'payments' => fn ($query) => $query
            ->where('payer_id', $student)->whereIn('status', ['succeeded', 'refunded'])
            ->where(fn ($query) => $query->whereNull('checkout_child_id')->orWhere('checkout_child_id', $student))
            ->orderByDesc('paid_at')->orderByDesc('id')->limit(1)]);
        $active = (clone $base)->where('status', 'active')->where('starts_at', '<=', now())->where('expires_at', '>', now())
            ->orderByDesc('starts_at')->orderByDesc('id')->first();
        $current = $active ?? (clone $base)->where('starts_at', '<=', now())->orderByDesc('starts_at')->orderByDesc('id')->first();
        $pending = $this->pending($student);
        $hasCurrentTerm = $active || (clone $base)->where('status', 'active')->where('expires_at', '>', now())->exists();
        $history = $base->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->orderByDesc('starts_at')->orderByDesc('id')->paginate(8)->through($this->subscription(...));

        return $this->private(['data' => [
            'current' => $current ? $this->subscription($current) : null,
            'history' => $history,
            'pending_payment' => $pending?->only(['id']),
            // An unfinished checkout is not a subscription and must not lock
            // the student out of choosing another plan.
            'can_purchase' => !$hasCurrentTerm,
        ]]);
    }

    public function payments(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $filters = $request->validate(['status' => 'sometimes|in:pending,succeeded,failed,cancelled,refunded',
            'page' => 'sometimes|integer|min:1']);
        $page = $this->ownedPayments($student)->with('plan:id,name')
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByRaw('COALESCE(paid_at, created_at) DESC')->orderByDesc('id')->paginate(10)->through($this->payment(...));
        return $this->private($page->toArray());
    }

    public function paymentDetails(Request $request, int $payment, PaymentService $refunds): JsonResponse
    {
        $student = $this->student($request);
        $record = $this->ownedPayments($student)->with(['plan:id,name', 'subscription'])
            ->findOrFail($payment);
        $pending = $this->pending($student);
        $hasActive = Subscription::where('owner_id', $student)->where('status', 'active')->where('expires_at', '>', now())->exists();
        $isCheckout = $record->payment_provider === 'stripe' && (int) $record->checkout_child_id === $student
            && str_starts_with((string) $record->transaction_reference, 'stripe-checkout:');
        $retry = $isCheckout && !$hasActive && !$pending && in_array($record->status, ['failed', 'cancelled'], true)
            && SubscriptionPlan::availableForCheckout()->whereKey($record->plan_id)->exists();

        return $this->private(['data' => [
            ...$this->payment($record),
            'duration_months' => $record->checkout_months !== null ? (int) $record->checkout_months : null,
            'credits_issued' => $record->subscription ? ($record->checkout_credits ?? $record->subscription->credits_total) : null,
            'subscription' => $record->subscription ? [
                ...$record->subscription->only(['id', 'starts_at', 'expires_at']),
                'status' => $this->status($record->subscription),
            ] : null,
            'checkout_plan_id' => $isCheckout && !$hasActive && ($retry || ($record->status === 'pending' && $pending?->id === $record->id))
                ? $record->plan_id : null,
            'refund_eligible' => $refunds->refundEligibility($record)['eligible'],
        ]]);
    }

    private function student(Request $request): int
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student', 403);
        $student = $this->access->student($actor, $actor->id);
        abort_unless($student->hasVerifiedEmail(), 403);
        return $student->id;
    }

    private function ownedPayments(int $student): Builder
    {
        return Payment::where('payer_id', $student)
            ->where(fn ($query) => $query->whereNull('checkout_child_id')->orWhere('checkout_child_id', $student))
            ->where(fn ($query) => $query->whereNull('subscription_id')->orWhereRelation('subscription', 'owner_id', $student));
    }

    private function pending(int $student): ?Payment
    {
        return $this->ownedPayments($student)->where('checkout_child_id', $student)->where('status', 'pending')->latest('id')->first();
    }

    private function payment(Payment $record): array
    {
        return [
            ...$record->only(['id', 'amount', 'currency', 'status']),
            'date' => $record->paid_at ?? $record->created_at,
            'plan_name' => $record->plan->name,
        ];
    }

    private function subscription(Subscription $record): array
    {
        $payment = $record->payments->first();
        $status = $this->status($record);
        $valid = collect([$record->credits_total, $record->credits_reserved, $record->credits_used, $record->credits_available])
            ->every(fn ($balance) => bccomp($balance, '0', 2) >= 0);
        return [
            ...$record->only(['id', 'starts_at', 'expires_at', 'credits_total', 'credits_reserved', 'credits_used']),
            'credits_available' => $record->isActive() && $valid ? $record->credits_available : null,
            'credits_consistent' => $valid,
            'is_active' => $record->isActive(),
            'expires_soon' => $record->isActive() && $record->expires_at->lte(now()->addDays(7)),
            'status' => $status,
            'plan_name' => $record->plan->name,
            'duration_months' => $payment?->checkout_months !== null ? (int) $payment->checkout_months : null,
            'payment_id' => $payment?->id,
        ];
    }

    private function status(Subscription $record): string
    {
        return $record->status === 'active' && $record->expires_at->lte(now()) ? 'expired' : $record->status;
    }

    private function private(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
