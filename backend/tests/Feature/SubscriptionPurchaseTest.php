<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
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
        $this->plan(['duration_months' => 12]);
        $this->plan(['is_active' => false]);
        $this->getJson(self::API.'/plans')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $plan)->assertJsonPath('data.0.price_jod', '18.750')
            ->assertJsonPath('data.0.checkout_amount', '26.45')->assertJsonPath('data.0.checkout_currency', 'USD')
            ->assertJsonPath('data.0.credits', '24.50')->assertJsonPath('data.0.duration_months', 3);
    }

    public function test_subscription_plan_seeder_keeps_only_month_one_three_and_six_active(): void
    {
        $legacyAnnual = $this->plan(['name' => 'خطة سنوية قديمة', 'duration_months' => 12]);
        $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);

        $active = SubscriptionPlan::query()->where('is_active', true)->orderBy('duration_months')->get();
        $this->assertSame([1, 3, 6], $active->pluck('duration_months')->all());
        $this->assertSame(['20.000', '55.000', '105.000'], $active->pluck('price_jod')->all());
        $this->assertSame(['20.00', '60.00', '120.00'], $active->pluck('credits')->all());
        $this->assertDatabaseHas('subscription_plans', ['id' => $legacyAnnual, 'is_active' => false]);
    }

    public function test_admin_cannot_create_or_reactivate_twelve_month_plan(): void
    {
        $legacyAnnual = $this->plan(['name' => 'خطة سنوية متوقفة', 'duration_months' => 12, 'is_active' => false]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']), 'web');

        $this->postJson('/api/admin/subscription-plans', [
            'name' => 'خطة سنوية جديدة', 'price_jod' => 200, 'credits' => 240,
            'duration_months' => 12, 'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('duration_months');

        $this->patchJson('/api/admin/subscription-plans/'.$legacyAnnual, ['is_active' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('duration_months');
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
            && $request['allowed_payment_method_types'] === ['card']
            && $request['client_reference_id'] === (string) $payment
            && $request['line_items'][0]['price_data']['unit_amount'] === 2645
            && $request['line_items'][0]['price_data']['currency'] === 'usd'
            && $request['adaptive_pricing']['enabled'] === 'false'
            && $request->hasHeader('Stripe-Version', \Stripe\Stripe::getApiVersion())
            && str_ends_with($request['success_url'], '/payment/success?payment='.$payment));

        $this->actingAs($this->student(), 'web')->getJson(self::API.'/payments/'.$payment)->assertNotFound();
        $this->actingAs($student, 'web')->getJson(self::API.'/payments/'.$payment)
            ->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.subscription', null)
            ->assertJsonPath('data.credits_added', null)->assertJsonPath('data.total_balance', null);
        $this->postJson('/api/stripe/checkout-webhook', $this->event($payload))->assertBadRequest();
        $this->deliver($this->event($payload, ['currency' => 'eur']))->assertBadRequest();
        $this->deliver($this->event($payload, ['amount_total' => 1]))->assertBadRequest();
        $this->deliver($this->event($payload, ['payment_status' => 'unpaid']))->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 0);
        DB::table('subscription_plans')->where('id', $plan)->update(['price_jod' => '99.00', 'credits' => '100', 'duration_months' => 12]);
        $this->getJson(self::API.'/plans/'.$plan)->assertOk()->assertJsonPath('data.plan.checkout_amount', '26.450')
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
            ->assertJsonPath('data.amount', '26.450')->assertJsonPath('data.duration_months', 3)
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.reference', (string) $payment)
            ->assertJsonPath('data.credits_added', '24.50')->assertJsonPath('data.total_balance', '24.50')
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
        $this->getJson(self::API.'/payments/'.$payment)->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.credits_added', null)->assertJsonPath('data.total_balance', null)
            ->assertJsonPath('data.subscription', null);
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
            ->assertJsonPath('data.subscription', null)->assertJsonPath('data.credits_added', null)
            ->assertJsonPath('data.total_balance', null);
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

    public function test_signed_inconsistent_sessions_cannot_issue_credits(): void
    {
        [, , $payload, $payment] = $this->pending();
        foreach ([['id' => 'cs_test_Other'], ['client_reference_id' => 'other'], ['livemode' => true], ['status' => 'open']] as $change) {
            $this->deliver($this->event($payload, $change))->assertBadRequest();
        }
        $this->deliver($this->event($payload, [], 'checkout.session.expired'))->assertBadRequest();
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'pending']);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_pending_session_requires_verified_success_before_activation(): void
    {
        [, , $payload, $payment] = $this->pending(['status' => 'complete', 'payment_status' => 'unpaid']);
        $this->checkout($payload)->assertCreated()->assertJsonPath('data.checkout_url', null);
        $event = $this->event($payload, ['status' => 'complete'], 'checkout.session.async_payment_succeeded');
        $this->deliver($event, 'whsec_wrong_fixture')->assertBadRequest();
        $this->deliver(['livemode' => true] + $event)->assertBadRequest();
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'pending']);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->deliver($event)->assertNoContent();
        $this->deliver($event)->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_retrieved_paid_session_and_late_webhook_issue_credits_once(): void
    {
        [, , $payload, $payment] = $this->pending(['status' => 'complete', 'payment_status' => 'paid']);
        $this->checkout($payload)->assertCreated()->assertJsonPath('data.checkout_url', null);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'succeeded']);
        $this->deliver($this->event($payload))->assertNoContent();
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertSame('24.50', Subscription::firstOrFail()->credits_available);
    }

    public function test_payment_result_recovers_server_confirmed_success_when_webhook_is_delayed(): void
    {
        [$student, , , $payment] = $this->pending(['status' => 'complete', 'payment_status' => 'paid']);
        $this->actingAs($student, 'web')->getJson(self::API.'/payments/'.$payment)->assertOk()
            ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.credits_added', '24.50')
            ->assertJsonPath('data.total_balance', '24.50')->assertJsonPath('data.subscription.is_active', true);
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_each_selected_package_issues_its_saved_credit_and_duration_snapshot(): void
    {
        config(['stripe_checkout.webhook_secret' => self::SECRET]);
        foreach ([['20.00', 1, '20.000'], ['60.00', 3, '55.000'], ['120.00', 6, '105.000'], ['240.00', 12, '200.000']] as [$credits, $months, $price]) {
            $student = $this->student();
            $plan = $this->plan(['credits' => $credits, 'duration_months' => $months, 'price_jod' => $price]);
            $requestId = (string) Str::uuid();
            $payment = DB::table('payments')->insertGetId([
                'payer_id' => $student->id, 'checkout_child_id' => $student->id, 'plan_id' => $plan,
                'checkout_credits' => $credits, 'checkout_months' => $months,
                'amount' => Payment::usdPrice($price), 'currency' => 'USD', 'payment_provider' => 'stripe',
                'transaction_reference' => 'stripe-checkout:'.$requestId, 'stripe_session_id' => 'cs_test_'.Str::random(24),
                'status' => 'pending',
            ]);
            $payload = ['plan_id' => $plan, 'request_id' => $requestId];
            $this->deliver($this->event($payload))->assertNoContent();
            $subscription = Subscription::where('owner_id', $student->id)->firstOrFail();
            $this->assertSame($credits, $subscription->credits_total);
            $this->actingAs($student, 'web')->getJson(self::API.'/payments/'.$payment)->assertOk()
                ->assertJsonPath('data.credits_added', $credits)->assertJsonPath('data.duration_months', $months);
        }
    }

    public function test_credits_from_confirmed_purchase_can_be_reserved_for_a_lesson(): void
    {
        $this->artisan('migrate', ['--path' => 'database/pending-migrations/2026_12_14_000001_add_paid_request_receipt_to_bookings_table.php'])
            ->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'UTC'));
        [$student, , $payload] = $this->pending();
        $this->deliver($this->event($payload))->assertNoContent();
        $subscription = Subscription::firstOrFail();

        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $teacher->teacherProfile()->forceCreate(['approval_status' => 'approved']);
        $teacher->teacherAvailabilities()->create(['day_of_week' => 1, 'start_time' => '12:45:00', 'end_time' => '16:00:00']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع شراء رصيد', 'level' => 'تأسيسي']);
        $title = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'عنوان شراء رصيد']);
        $lesson = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic,
            'curriculum_lesson_id' => $title, 'title' => 'عنوان شراء رصيد', 'description' => 'اختبار الحجز',
            'duration_minutes' => 45, 'price_credits' => 6.25, 'status' => 'approved']);
        $selection = ['teacher_id' => $teacher->id, 'lesson_id' => $lesson, 'starts_at' => '2026-12-14T10:00:00.000Z'];

        $this->actingAs($student, 'web')->getJson('/api/booking/review?'.http_build_query($selection))->assertOk()
            ->assertJsonPath('data.credits.available', '24.50')->assertJsonPath('data.credits.remaining', '18.25');
        $bookingResponse = $this->postJson('/api/booking/confirm', $selection + ['expected_price' => '6.25', 'expected_duration' => 45,
            'subscription_id' => $subscription->id, 'request_id' => (string) Str::uuid()], ['Origin' => 'http://localhost:5173']);
        $this->assertSame(201, $bookingResponse->status(), $bookingResponse->getContent());
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id,
            'credits_total' => '24.50', 'credits_reserved' => '6.25', 'credits_used' => '0.00']);
    }

    public function test_retrieved_expiry_releases_pending_checkout(): void
    {
        [, , $payload, $payment] = $this->pending(['status' => 'expired', 'payment_status' => 'unpaid']);
        $this->checkout($payload)->assertCreated()->assertJsonPath('data.checkout_url', null);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'cancelled']);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    private function pending(array $retrieved = [], array $planAttributes = []): array
    {
        config(['stripe_checkout.secret' => 'sk_test_mock', 'stripe_checkout.webhook_secret' => self::SECRET]);
        $student = $this->student();
        $plan = $this->plan($planAttributes);
        $payload = ['plan_id' => $plan, 'request_id' => (string) Str::uuid()];
        $planPrice = DB::table('subscription_plans')->where('id', $plan)->value('price_jod');
        $checkoutAmount = Payment::usdPrice((string) $planPrice);
        Http::preventStrayRequests();
        $session = [
            'id' => 'cs_test_'.Str::random(24), 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/mock',
            'object' => 'checkout.session', 'mode' => 'payment', 'currency' => 'usd',
            'amount_total' => (int) bcmul($checkoutAmount, '100', 0),
            'status' => 'open', 'metadata' => ['checkout_reference' => 'stripe-checkout:'.$payload['request_id']],
        ];
        Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => fn ($request) =>
            Http::response($request->method() === 'GET' ? $retrieved + $session : $session)]);
        $this->actingAs($student, 'web')->withSession([]);
        $response = $this->checkout($payload);
        $this->assertSame(201, $response->status(), $response->getContent());
        $payment = $response->json('data.payment_id');
        return [$student, $plan, $payload, $payment];
    }

    private function checkout(array $payload)
    {
        return $this->postJson(self::API.'/checkout', $payload, ['Origin' => 'http://localhost:5173']);
    }

    private function event(array $payload, array $session = [], string $type = 'checkout.session.completed'): array
    {
        $payment = Payment::where('transaction_reference', 'stripe-checkout:'.$payload['request_id'])->first();
        $amount = $payment?->amount ?? '26.450';
        $currency = strtolower($payment?->currency ?? 'USD');
        return ['livemode' => false, 'type' => $type, 'data' => ['object' => $session + [
            'id' => $payment?->stripe_session_id ?? 'cs_test_Subscription01', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'amount_total' => (int) bcmul($amount, $currency === 'jod' ? '1000' : '100', 0), 'currency' => $currency,
            'client_reference_id' => $payment ? (string) $payment->id : null,
            'metadata' => ['checkout_reference' => 'stripe-checkout:'.$payload['request_id']],
        ]]];
    }

    private function deliver(array $event, string $secret = self::SECRET)
    {
        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $time = time();
        $signature = hash_hmac('sha256', $time.'.'.$raw, $secret);
        return $this->call('POST', '/api/stripe/checkout-webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$signature", 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $raw);
    }
}
