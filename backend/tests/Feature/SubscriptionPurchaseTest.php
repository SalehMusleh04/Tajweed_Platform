<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/subscription-purchase';
    private const SECRET = 'whsec_subscription_test';

    public function test_catalog_exposes_only_available_plans_with_exact_terms(): void
    {
        $plan = $this->plan();
        $this->plan(['is_active' => false]);
        $this->getJson(self::API.'/plans')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $plan)->assertJsonPath('data.0.price_jod', '18.750')
            ->assertJsonPath('data.0.credits', '24.50')->assertJsonPath('data.0.duration_months', 3);
    }

    public function test_checkout_rejects_unauthorized_and_manipulated_requests(): void
    {
        $payload = ['plan_id' => $this->plan(), 'request_id' => (string) Str::uuid()];
        $this->checkout($payload)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'teacher']), 'web');
        $this->checkout($payload)->assertForbidden();
        $this->actingAs($this->student(['date_of_birth' => now()->subYears(14)]), 'web');
        $this->checkout($payload)->assertForbidden();
        $this->actingAs($this->student(['email_verified_at' => null]), 'web');
        $this->checkout($payload)->assertForbidden()->assertJsonPath('message', 'email_required');
        $this->actingAs($this->student(), 'web')->withSession([]);
        $this->checkout($payload + ['amount' => '1.00'])->assertUnprocessable();
        $this->checkout($payload + ['currency' => 'USD'])->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_checkout_snapshot_status_ownership_and_exactly_once_activation(): void
    {
        [$student, $plan, $payload, $payment] = $this->pending();
        $this->checkout([...$payload, 'request_id' => (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('data.payment_id', $payment);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request['line_items'][0]['price_data']['unit_amount'] === 18750
            && $request['line_items'][0]['price_data']['currency'] === 'jod'
            && $request['adaptive_pricing']['enabled'] === 'false'
            && $request->hasHeader('Stripe-Version', \Stripe\Stripe::getApiVersion())
            && str_ends_with($request['success_url'], '/payment/success?payment='.$payment));

        $this->actingAs($this->student(), 'web')->getJson(self::API.'/payments/'.$payment)->assertNotFound();
        $this->actingAs($student, 'web')->getJson(self::API.'/payments/'.$payment)
            ->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.subscription', null);
        $this->postJson('/api/stripe/checkout-webhook', $this->event($payload))->assertBadRequest();
        $this->deliver($this->event($payload, ['currency' => 'usd']))->assertBadRequest();
        $this->deliver($this->event($payload, ['amount_total' => 1]))->assertBadRequest();
        $this->deliver($this->event($payload, ['payment_status' => 'unpaid']))->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 0);
        DB::table('subscription_plans')->where('id', $plan)->update(['price_jod' => '99.00', 'credits' => '100', 'duration_months' => 12]);
        $this->getJson(self::API.'/plans/'.$plan)->assertOk()->assertJsonPath('data.plan.price_jod', '18.750')
            ->assertJsonPath('data.plan.duration_months', 3)->assertJsonPath('data.plan.credits', '24.50');
        $this->deliver($this->event($payload))->assertNoContent();
        $this->deliver($this->event($payload))->assertNoContent();
        $this->deliver($this->event($payload, ['payment_status' => 'unpaid'], 'checkout.session.expired'))->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 1);
        $subscription = Subscription::firstOrFail();
        $this->assertSame($student->id, $subscription->owner_id);
        $this->assertSame('24.50', $subscription->credits_available);
        $this->assertTrue($subscription->expires_at->eq($subscription->starts_at->copy()->addMonthsNoOverflow(3)));
        $this->getJson(self::API.'/payments/'.$payment)->assertOk()->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.amount', '18.750')->assertJsonPath('data.duration_months', 3)
            ->assertJsonPath('data.subscription.credits_total', '24.50')->assertJsonMissingPath('data.stripe_session_id');
        $this->checkout([...$payload, 'request_id' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('message', 'active_subscription');
        $this->travelTo($subscription->expires_at->copy()->addMinute());
        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->assertSame('expired', $subscription->fresh()->status);
    }

    public function test_failure_never_activates_and_transaction_can_be_retried(): void
    {
        [, , $payload, $payment] = $this->pending();
        $this->deliver($this->event($payload, ['payment_status' => 'unpaid'], 'checkout.session.async_payment_failed'))->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'failed']);
        $fail = true;
        Event::listen('eloquent.saving: '.\App\Models\Payment::class, function () use (&$fail): void {
            if ($fail) throw new \RuntimeException('Simulated payment record failure');
        });
        $this->deliver($this->event($payload))->assertServerError();
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'failed']);
        $fail = false;
        $this->deliver($this->event($payload))->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_live_key_is_rejected_before_the_provider_is_contacted(): void
    {
        config(['stripe_checkout.secret' => 'sk_live_'.'fixture', 'stripe_checkout.webhook_secret' => self::SECRET]);
        Http::fake();
        $this->actingAs($this->student(), 'web')->withSession([]);
        $this->checkout(['plan_id' => $this->plan(), 'request_id' => (string) Str::uuid()])->assertServiceUnavailable();
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_expired_session_cancels_pending_payment_without_issuing_credits(): void
    {
        [, , $payload, $payment] = $this->pending();
        $this->deliver($this->event($payload, ['payment_status' => 'unpaid'], 'checkout.session.expired'))->assertNoContent();
        $this->getJson(self::API.'/payments/'.$payment)->assertOk()->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.subscription', null);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    private function plan(array $attributes = []): int
    {
        return DB::table('subscription_plans')->insertGetId($attributes + [
            'name' => 'خطة تجريبية', 'price_jod' => '18.750', 'credits' => '24.50', 'duration_months' => 3,
        ]);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => 'student', 'status' => 'active', 'date_of_birth' => '1995-01-01']);
    }

    private function pending(): array
    {
        config(['stripe_checkout.secret' => 'sk_test_mock', 'stripe_checkout.webhook_secret' => self::SECRET]);
        $student = $this->student();
        $plan = $this->plan();
        $payload = ['plan_id' => $plan, 'request_id' => (string) Str::uuid()];
        Http::preventStrayRequests();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => Http::response([
            'id' => 'cs_test_Subscription01', 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/mock',
            'object' => 'checkout.session', 'mode' => 'payment', 'currency' => 'jod', 'amount_total' => 18750,
            'status' => 'open', 'metadata' => ['checkout_reference' => 'stripe-checkout:'.$payload['request_id']],
        ])]);
        $this->actingAs($student, 'web')->withSession([]);
        $payment = $this->checkout($payload)->assertCreated()->json('data.payment_id');
        return [$student, $plan, $payload, $payment];
    }

    private function checkout(array $payload)
    {
        return $this->postJson(self::API.'/checkout', $payload, ['Origin' => 'http://localhost:5173']);
    }

    private function event(array $payload, array $session = [], string $type = 'checkout.session.completed'): array
    {
        return ['livemode' => false, 'type' => $type, 'data' => ['object' => $session + [
            'id' => 'cs_test_Subscription01', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'amount_total' => 18750, 'currency' => 'jod',
            'metadata' => ['checkout_reference' => 'stripe-checkout:'.$payload['request_id']],
        ]]];
    }

    private function deliver(array $event)
    {
        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $time = time();
        $signature = hash_hmac('sha256', $time.'.'.$raw, self::SECRET);
        return $this->call('POST', '/api/stripe/checkout-webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$signature", 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $raw);
    }
}
