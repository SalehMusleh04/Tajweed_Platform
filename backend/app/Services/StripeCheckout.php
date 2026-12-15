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

    public function start(User $parent, int $child, int $planId, string $key): array
    {
        $self = $parent->id === $child;
        if ($self) abort_unless($parent->hasVerifiedEmail(), 403, 'email_required');
        $secret = config('stripe_checkout.secret');
        $signingSecret = config('stripe_checkout.webhook_secret');
        abort_unless(is_string($secret) && str_starts_with($secret,'sk_test_')
            && is_string($signingSecret) && str_starts_with($signingSecret, 'whsec_'),
            503,'الدفع التجريبي غير مهيأ.');
        $website = rtrim((string) config('cors.allowed_origins.0'), '/');
        if ($self) {
            $origin = parse_url($website);
            abort_unless(is_array($origin) && in_array($origin['scheme'] ?? null, ['http', 'https'], true)
                && !empty($origin['host']) && !array_diff(array_keys($origin), ['scheme', 'host', 'port']),
                503, 'عنوان واجهة الدفع غير مهيأ.');
        }
        $this->access->student($parent, $child);
        $reference = 'stripe-checkout:'.$key;
        $payment = DB::transaction(function () use ($parent,$child,$planId,$reference,$self): Payment {
            $student = $this->access->lock($parent,$child);
            if ($self) abort_unless($student->hasVerifiedEmail(), 403, 'email_required');
            $existing = Payment::where('transaction_reference',$reference)->first();
            if ($existing) {
                abort_unless($existing->payer_id === $parent->id && $existing->checkout_child_id === $child
                    && $existing->plan_id === $planId && ($self || $existing->status === 'pending'),409);
                abort_if($self && $existing->status === 'pending' && $this->hasActiveSubscription($child), 409, 'active_subscription');
                return $existing;
            }
            abort_if($this->hasActiveSubscription($child), 409, 'active_subscription');
            $pending = Payment::where('checkout_child_id',$child)->where('status','pending')->first();
            if ($pending) {
                abort_unless($self && (int) $pending->payer_id === $child && (int) $pending->plan_id === $planId
                    && $pending->payment_provider === 'stripe' && str_starts_with((string) $pending->transaction_reference, 'stripe-checkout:'),
                    409, 'checkout_pending');
                return $pending;
            }
            $plan = SubscriptionPlan::availableForCheckout()->findOrFail($planId);
            abort_unless(bccomp($plan->credits,'0',2)>0,409);
            $this->minorUnits($plan->price_jod);
            $payment = new Payment();
            $payment->forceFill(['payer_id'=>$parent->id,'plan_id'=>$planId,'checkout_child_id'=>$child,
                'checkout_credits'=>$plan->credits,'checkout_months'=>$plan->duration_months,'amount'=>$plan->price_jod,
                'currency'=>'JOD','payment_provider'=>'stripe','transaction_reference'=>$reference,'status'=>'pending'])->save();
            return $payment;
        },3);

        if ($payment->status !== 'pending') return ['checkout_url'=>null,'payment_id'=>$payment->id];
        $reference = $payment->transaction_reference;
        try {
            $client = Http::baseUrl('https://api.stripe.com/v1')->withoutRedirecting()->withToken($secret)->timeout(10)->asForm();
            if ($self) $client->withHeaders(['Stripe-Version' => Stripe::getApiVersion()]);
            if ($payment->stripe_session_id) {
                $response = $client->get('/checkout/sessions/'.$payment->stripe_session_id);
            } else {
                $success = $self ? $website.'/payment/success?payment='.$payment->id : $website.'/account?checkout=return';
                $cancel = $self ? $website.'/payment/cancelled?payment='.$payment->id : $website.'/account?checkout=cancel';
                $response = $client->withHeaders(['Idempotency-Key'=>$reference])->post('/checkout/sessions',[
                    'mode'=>'payment','payment_method_types'=>['card'], 'success_url'=>$success,
                    'cancel_url'=>$cancel, 'metadata'=>['checkout_reference'=>$reference],
                    ...($self ? ['adaptive_pricing' => ['enabled' => 'false']] : []),
                    'payment_intent_data'=>['metadata'=>['checkout_reference'=>$reference]],
                    'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'jod',
                        'unit_amount'=>$this->minorUnits($payment->amount),
                        'product_data'=>['name'=>'Tajweed subscription #'.$payment->plan_id]]]],
                ]);
            }
        } catch (ConnectionException) {
            abort(502, 'تعذّر الوصول إلى الدفع التجريبي. أعد المحاولة بنفس الطلب.');
        }
        abort_unless($response->successful(),502,'تعذّر الوصول إلى الدفع التجريبي. أعد المحاولة بنفس الطلب.');
        $session = $response->json();
        abort_unless(($session['livemode'] ?? null) === false && preg_match('/\Acs_test_[A-Za-z0-9]+\z/', $session['id'] ?? '')
            && (!$payment->stripe_session_id || $payment->stripe_session_id === $session['id']),502);
        if ($self) {
            abort_unless(($session['object'] ?? null) === 'checkout.session' && ($session['mode'] ?? null) === 'payment'
                && ($session['currency'] ?? null) === 'jod' && ($session['amount_total'] ?? null) === $this->minorUnits($payment->amount)
                && ($session['metadata']['checkout_reference'] ?? null) === $reference
                && in_array($session['status'] ?? null, ['open', 'complete', 'expired'], true), 502,
                'بيانات جلسة الدفع التجريبي لا تطابق الطلب.');
        }
        if ($self && in_array($session['status'] ?? null, ['complete', 'expired'], true)) {
            return ['checkout_url'=>null,'payment_id'=>$payment->id];
        }
        $url = $session['url'] ?? '';
        abort_unless(parse_url($url,PHP_URL_HOST) === 'checkout.stripe.com' && parse_url($url,PHP_URL_SCHEME) === 'https',502);
        DB::transaction(function () use ($payment,$session): void {
            $record = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_if($record->stripe_session_id && $record->stripe_session_id !== $session['id'],409);
            $record->stripe_session_id = $session['id'];
            $record->save();
        });
        return ['checkout_url'=>$url,'payment_id'=>$payment->id];
    }

    public function hasActiveSubscription(int $student): bool
    {
        return Subscription::where('owner_id',$student)->where('status','active')->where('expires_at','>',now())->exists();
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
        $reference = $session['metadata']['checkout_reference'] ?? null;
        if (!is_string($reference) || !str_starts_with($reference,'stripe-checkout:')) return;
        $payment = Payment::where('transaction_reference',$reference)->first();
        if (!$payment || !$payment->checkout_child_id || $payment->payment_provider !== 'stripe' || $payment->currency !== 'JOD') return;
        if ($type === 'payment_intent.payment_failed') {
            if ($payment->status === 'pending' && ($session['object'] ?? '') === 'payment_intent'
                && ($session['currency'] ?? '') === 'jod' && ($session['amount'] ?? null) === $this->minorUnits($payment->amount)
                && is_string($event['id'] ?? null)) {
                $this->notifications->send([$payment->payer_id],'payment.failed','تعذّرت محاولة الدفع',
                    'يمكنك إعادة المحاولة من جلسة الدفع نفسها.','payment',$payment->id,$event['id']);
            }
            return;
        }
        $paid = in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded'],true);
        if ($paid && ($session['payment_status'] ?? '') !== 'paid') return;
        DB::transaction(function () use ($payment,$session,$paid,$type): void {
            User::withTrashed()->lockForUpdate()->findOrFail($payment->checkout_child_id);
            $record = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            abort_unless(($session['object'] ?? '') === 'checkout.session' && ($session['mode'] ?? '') === 'payment'
                && preg_match('/\Acs_test_[A-Za-z0-9]+\z/', $session['id'] ?? '')
                && (!$record->stripe_session_id || $record->stripe_session_id === $session['id'])
                && ($session['amount_total'] ?? null) === $this->minorUnits($record->amount)
                && ($session['currency'] ?? '') === 'jod',400);
            if ($record->status === 'succeeded' || (!$paid && $record->status !== 'pending')) return;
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
                if ((int) $record->payer_id !== (int) $record->checkout_child_id) {
                    $this->notifications->send([$record->payer_id], 'subscription.active', 'تفعّل الاشتراك',
                        'تم تفعيل اشتراك الطالب.', 'subscription', $subscription->id, 'stripe-activation');
                }
            }
            $record->stripe_session_id = $session['id'];
            $record->status = $paid ? 'succeeded' : ($type === 'checkout.session.expired' ? 'cancelled' : 'failed');
            $record->save();
        },3);
    }

    private function minorUnits(string $jod): int
    {
        $amount = (int) bcmul($jod,'1000',0);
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
