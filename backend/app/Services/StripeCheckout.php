<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use JsonException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Stripe;
use Stripe\WebhookSignature;

class StripeCheckout
{
    public function __construct(private BookingAccess $access, private WorkflowNotifications $notifications) {}

    public function start(User $actor, int $studentId, int $planId, string $key): array
    {
        abort_unless($actor->hasVerifiedEmail(), 403, 'email_required');
        $secret = config('stripe_checkout.secret');
        $signingSecret = config('stripe_checkout.webhook_secret');
        abort_unless(is_string($secret) && str_starts_with($secret,'sk_test_')
            && is_string($signingSecret) && str_starts_with($signingSecret, 'whsec_'),
            503,'الدفع التجريبي غير مهيأ.');
        $website = rtrim((string) config('cors.allowed_origins.0'), '/');
        {
            $origin = parse_url($website);
            abort_unless(is_array($origin) && in_array($origin['scheme'] ?? null, ['http', 'https'], true)
                && !empty($origin['host']) && !array_diff(array_keys($origin), ['scheme', 'host', 'port']),
                503, 'عنوان واجهة الدفع غير مهيأ.');
        }
        $this->access->student($actor, $studentId);
        $reference = 'stripe-checkout:'.$key;
        // A checkout session is only a payment attempt. If the student picked
        // another plan, close the old Stripe session before creating a new one.
        $pending = Payment::where('checkout_child_id', $studentId)
            ->where('status', 'pending')->where('payment_provider', 'stripe')
            ->where('transaction_reference', 'like', 'stripe-checkout:%')->latest('id')->first();
        if ($pending && ((int) $pending->plan_id !== $planId || (int) $pending->payer_id !== $actor->id)) {
            $expired = $this->expirePendingCheckout($pending);
            abort_if($this->hasActiveSubscription($studentId), 409, 'active_subscription');
            abort_unless($expired, 409, 'checkout_pending');
        }
        $payment = DB::transaction(function () use ($actor,$studentId,$planId,$reference): Payment {
            $student = $this->access->lock($actor,$studentId);
            abort_unless($student->hasVerifiedEmail(), 403, 'email_required');
            $existing = Payment::where('transaction_reference',$reference)->first();
            if ($existing) {
                abort_unless($existing->payer_id === $actor->id && $existing->checkout_child_id === $studentId
                    && $existing->plan_id === $planId,409);
                abort_if($existing->status === 'pending' && $this->hasActiveSubscription($studentId), 409, 'active_subscription');
                return $existing;
            }
            abort_if($this->hasActiveSubscription($studentId), 409, 'active_subscription');
            $pending = Payment::where('checkout_child_id',$studentId)->where('status','pending')->first();
            if ($pending) {
                abort_unless((int) $pending->payer_id === $studentId && (int) $pending->plan_id === $planId
                    && $pending->payment_provider === 'stripe' && str_starts_with((string) $pending->transaction_reference, 'stripe-checkout:'),
                    409, 'checkout_pending');
                return $pending;
            }
            $plan = SubscriptionPlan::availableForCheckout()->findOrFail($planId);
            abort_unless(bccomp($plan->credits,'0',2)>0,409);
            $currency = 'USD';
            $amount = Payment::usdPrice($plan->price_jod);
            $this->minorUnits($amount, $currency);
            $payment = new Payment();
            $payment->forceFill(['payer_id'=>$actor->id,'plan_id'=>$planId,'checkout_child_id'=>$studentId,
                'checkout_credits'=>$plan->credits,'checkout_months'=>$plan->duration_months,'amount'=>$amount,
                'currency'=>$currency,'payment_provider'=>'stripe','transaction_reference'=>$reference,'status'=>'pending'])->save();
            return $payment;
        },3);

        if ($payment->status !== 'pending') return ['checkout_url'=>null,'payment_id'=>$payment->id];
        $reference = $payment->transaction_reference;
        try {
            $client = Http::baseUrl('https://api.stripe.com/v1')->withoutRedirecting()->withToken($secret)->timeout(10)->asForm();
            $client->withHeaders(['Stripe-Version' => Stripe::getApiVersion()]);
            if ($payment->stripe_session_id) {
                $response = $client->get('/checkout/sessions/'.$payment->stripe_session_id);
            } else {
                $success = $website.'/payment/success?payment='.$payment->id;
                $cancel = $website.'/payment/cancelled?payment='.$payment->id;
                $response = $client->withHeaders(['Idempotency-Key'=>$reference])->post('/checkout/sessions',[
                    'mode'=>'payment',
                    'allowed_payment_method_types' => ['card'],
                    'success_url'=>$success,
                    'cancel_url'=>$cancel, 'metadata'=>['checkout_reference'=>$reference],
                    'client_reference_id' => (string) $payment->id,
                    'adaptive_pricing' => ['enabled' => 'false'],
                    'payment_intent_data'=>['metadata'=>['checkout_reference'=>$reference]],
                    'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>strtolower($payment->currency),
                        'unit_amount'=>$this->minorUnits($payment->amount, $payment->currency),
                        'product_data'=>['name'=>'Tajweed subscription #'.$payment->plan_id]]]],
                ]);
            }
        } catch (ConnectionException) {
            abort(502, 'تعذّر الوصول إلى الدفع التجريبي. أعد المحاولة بنفس الطلب.');
        }
        abort_unless($response->successful(),502,'تعذّر الوصول إلى الدفع التجريبي. أعد المحاولة بنفس الطلب.');
        $session = $response->json();
        abort_unless(($session['livemode'] ?? null) === false && is_string($session['id'] ?? null)
            && preg_match('/\Acs_test_[A-Za-z0-9]+\z/', $session['id'])
            && (!isset($session['client_reference_id']) || $session['client_reference_id'] === (string) $payment->id)
            && (!$payment->stripe_session_id || $payment->stripe_session_id === $session['id']),502);
            abort_unless(($session['object'] ?? null) === 'checkout.session' && ($session['mode'] ?? null) === 'payment'
                && ($session['currency'] ?? null) === strtolower($payment->currency) && ($session['amount_total'] ?? null) === $this->minorUnits($payment->amount, $payment->currency)
                && ($session['metadata']['checkout_reference'] ?? null) === $reference
                && in_array($session['status'] ?? null, ['open', 'complete', 'expired'], true), 502,
                'بيانات جلسة الدفع التجريبي لا تطابق الطلب.');
        if (in_array($session['status'] ?? null, ['complete', 'expired'], true)) {
            // Recover a missed webhook from a server-authenticated Stripe response.
            $type = $session['status'] === 'expired' ? 'checkout.session.expired' : 'checkout.session.completed';
            $this->confirmSession($payment, $session, $type);
            return ['checkout_url'=>null,'payment_id'=>$payment->id];
        }
        $url = $session['url'] ?? '';
        abort_unless(parse_url($url,PHP_URL_HOST) === 'checkout.stripe.com' && parse_url($url,PHP_URL_SCHEME) === 'https',502);
        $open = DB::transaction(function () use ($payment,$session): bool {
            $record = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_if($record->stripe_session_id && $record->stripe_session_id !== $session['id'],409);
            if ($record->status !== 'pending') return false;
            $record->stripe_session_id = $session['id'];
            $record->save();
            return true;
        });
        return ['checkout_url'=>$open ? $url : null,'payment_id'=>$payment->id];
    }

    private function expirePendingCheckout(Payment $payment): bool
    {
        $secret = config('stripe_checkout.secret');
        if (!$payment->stripe_session_id) {
            // A session id is saved before its URL is returned to the browser.
            // If it is still missing, safely retire the abandoned local attempt.
            return DB::transaction(function () use ($payment): bool {
                $record = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                if ($record->status !== 'pending') return $record->status === 'cancelled';
                if ($record->stripe_session_id) return false;
                $record->status = 'cancelled';
                $record->save();
                return true;
            }, 3);
        }
        if (!is_string($secret) || !str_starts_with($secret, 'sk_test_')) return false;

        try {
            $response = Http::baseUrl('https://api.stripe.com/v1')->withoutRedirecting()->withToken($secret)
                ->withHeaders(['Stripe-Version' => Stripe::getApiVersion()])->timeout(8)
                ->post('/checkout/sessions/'.$payment->stripe_session_id.'/expire');
        } catch (ConnectionException) {
            return false;
        }

        if ($response->successful()) {
            $session = $response->json();
            if (is_array($session) && ($session['livemode'] ?? null) === false
                && ($session['id'] ?? null) === $payment->stripe_session_id
                && ($session['object'] ?? null) === 'checkout.session' && ($session['mode'] ?? null) === 'payment'
                && ($session['status'] ?? null) === 'expired' && ($session['payment_status'] ?? null) === 'unpaid'
                && ($session['currency'] ?? null) === strtolower($payment->currency)
                && ($session['amount_total'] ?? null) === $this->minorUnits($payment->amount, $payment->currency)
                && ($session['metadata']['checkout_reference'] ?? null) === $payment->transaction_reference
                && (!isset($session['client_reference_id']) || $session['client_reference_id'] === (string) $payment->id)) {
                $this->confirmSession($payment, $session, 'checkout.session.expired');
                return $payment->fresh()->status === 'cancelled';
            }
        }

        // Stripe may report that checkout already completed. Reconcile it from
        // Stripe before allowing another payment attempt.
        $this->refreshPending($payment);
        return $payment->fresh()->status === 'cancelled';
    }

    public function hasActiveSubscription(int $student): bool
    {
        return Subscription::where('owner_id',$student)->where('status','active')->where('expires_at','>',now())->exists();
    }

    public function refreshPending(Payment $payment): void
    {
        $secret = config('stripe_checkout.secret');
        if ($payment->status !== 'pending' || !$payment->stripe_session_id
            || !is_string($secret) || !str_starts_with($secret, 'sk_test_')) return;

        try {
            $response = Http::baseUrl('https://api.stripe.com/v1')->withoutRedirecting()->withToken($secret)
                ->withHeaders(['Stripe-Version' => Stripe::getApiVersion()])->timeout(8)
                ->get('/checkout/sessions/'.$payment->stripe_session_id);
        } catch (ConnectionException) {
            return;
        }
        if (!$response->successful()) return;
        $session = $response->json();
        if (!is_array($session) || ($session['livemode'] ?? null) !== false
            || ($session['id'] ?? null) !== $payment->stripe_session_id
            || !preg_match('/\\Acs_test_[A-Za-z0-9]+\\z/', $session['id'])
            || ($session['object'] ?? null) !== 'checkout.session' || ($session['mode'] ?? null) !== 'payment'
            || ($session['currency'] ?? null) !== strtolower($payment->currency)
            || ($session['amount_total'] ?? null) !== $this->minorUnits($payment->amount, $payment->currency)
            || ($session['metadata']['checkout_reference'] ?? null) !== $payment->transaction_reference
            || (isset($session['client_reference_id']) && $session['client_reference_id'] !== (string) $payment->id)) return;

        $status = $session['status'] ?? null;
        if ($status === 'complete' && ($session['payment_status'] ?? null) === 'paid') {
            $this->confirmSession($payment, $session, 'checkout.session.completed');
        } elseif ($status === 'expired' && ($session['payment_status'] ?? null) === 'unpaid') {
            $this->confirmSession($payment, $session, 'checkout.session.expired');
        }
    }

    public function webhook(string $raw, string $signature): void
    {
        $this->assertSignature($raw,$signature);
        try {
            $event = json_decode($raw,true,flags:JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }
        abort_unless(is_array($event) && ($event['livemode'] ?? null) === false,400);
        $type = $event['type'] ?? '';
        if (!in_array($type,['payment_intent.payment_failed','checkout.session.completed','checkout.session.expired','checkout.session.async_payment_failed',
            'checkout.session.async_payment_succeeded'],true)) return;
        $session = $event['data']['object'] ?? [];
        abort_unless(is_array($session) && ($session['livemode'] ?? false) === false, 400);
        $reference = $session['metadata']['checkout_reference'] ?? null;
        if (!is_string($reference) || !str_starts_with($reference,'stripe-checkout:')) return;
        $payment = Payment::where('transaction_reference',$reference)->first();
        if (!$payment || !$payment->checkout_child_id || $payment->payment_provider !== 'stripe' || !in_array($payment->currency, ['USD', 'JOD'], true)) return;
        if ($type === 'payment_intent.payment_failed') {
            if ($payment->status === 'pending' && ($session['object'] ?? '') === 'payment_intent'
                && ($session['currency'] ?? '') === strtolower($payment->currency) && ($session['amount'] ?? null) === $this->minorUnits($payment->amount, $payment->currency)
                && is_string($event['id'] ?? null)) {
                $this->notifications->send([$payment->payer_id],'payment.failed','تعذّرت محاولة الدفع',
                    'يمكنك إعادة المحاولة من جلسة الدفع نفسها.','payment',$payment->id,$event['id']);
            }
            return;
        }
        $this->confirmSession($payment, $session, $type);
    }

    private function confirmSession(Payment $payment, array $session, string $type): void
    {
        $expectedStatus = $type === 'checkout.session.expired' ? 'expired' : 'complete';
        abort_if(isset($session['status']) && $session['status'] !== $expectedStatus, 400);
        $paid = in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded'],true);
        if ($paid && ($session['payment_status'] ?? '') !== 'paid') return;
        abort_if(!$paid && ($session['payment_status'] ?? '') !== 'unpaid', 400);
        DB::transaction(function () use ($payment,$session,$paid,$type): void {
            User::withTrashed()->lockForUpdate()->findOrFail($payment->checkout_child_id);
            $record = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $clientReference = $session['client_reference_id'] ?? null;
            abort_unless(($record->stripe_session_id || $clientReference === (string) $record->id)
                && ($clientReference === null || $clientReference === (string) $record->id)
                && ($session['metadata']['checkout_reference'] ?? null) === $record->transaction_reference
                && $record->payment_provider === 'stripe' && $record->currency === $payment->currency
                && ($session['object'] ?? '') === 'checkout.session' && ($session['mode'] ?? '') === 'payment'
                && is_string($session['id'] ?? null)
                && preg_match('/\Acs_test_[A-Za-z0-9]+\z/', $session['id'] ?? '')
                && (!$record->stripe_session_id || $record->stripe_session_id === $session['id'])
                && ($session['amount_total'] ?? null) === $this->minorUnits($record->amount, $record->currency)
                && ($session['currency'] ?? '') === strtolower($payment->currency),400);
            if ($record->status === 'succeeded' || $record->subscription_id || (!$paid && $record->status !== 'pending')) return;
            if ($paid) {
                abort_if(Subscription::where('owner_id',$record->checkout_child_id)->where('status','active')
                    ->where('expires_at','>',now())->exists(),409,'An overlapping subscription requires reconciliation.');
                $start = CarbonImmutable::now();
                $subscription = new Subscription();
                $subscription->forceFill(['owner_id'=>$record->checkout_child_id,'plan_id'=>$record->plan_id,
                    'credits_total'=>$record->checkout_credits,'starts_at'=>$start,
                    'expires_at'=>$start->addMonthsNoOverflow($record->checkout_months),'status'=>'active'])->save();
                $record->subscription_id = $subscription->id;
                $record->paid_at = $start;
            }
            $record->stripe_session_id = $session['id'];
            $record->status = $paid ? 'succeeded' : ($type === 'checkout.session.expired' ? 'cancelled' : 'failed');
            $record->save();
        },3);
    }

    private function minorUnits(string $major, string $currency): int
    {
        if ($currency === 'USD') {
            $cents = (int) bcmul($major, '100', 0);
            abort_unless($cents >= 50 && $cents <= 99999999 && bccomp($major, bcdiv((string) $cents, '100', 2), 3) === 0, 409);
            return $cents;
        }
        abort_unless($currency === 'JOD', 409);
        $amount = (int) bcmul($major,'1000',0);
        abort_unless($amount > 0 && $amount % 10 === 0,409,'قيمة الخطة لا تتوافق مع دقة Stripe للدينار.');
        return $amount;
    }

    private function assertSignature(string $raw,string $signature): void
    {
        $secret = config('stripe_checkout.webhook_secret');
        abort_unless(is_string($secret) && str_starts_with($secret,'whsec_'),503);
        try {
            WebhookSignature::verifyHeader($raw, $signature, $secret, 300);
        } catch (SignatureVerificationException) {
            abort(400);
        }
    }
}
