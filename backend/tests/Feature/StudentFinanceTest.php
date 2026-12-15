<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_reads_require_an_authorized_student_and_hide_foreign_records(): void
    {
        $this->getJson('/api/student/payments')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'parent', 'status' => 'active']), 'web')
            ->getJson('/api/student/subscriptions')->assertForbidden();
        $this->actingAs($this->student(['date_of_birth' => now()->subYears(14)]), 'web')
            ->getJson('/api/student/payments')->assertForbidden();
        $this->actingAs($this->student(['email_verified_at' => null]), 'web')->getJson('/api/student/subscriptions')->assertForbidden();

        $student = $this->student();
        $other = $this->student();
        $plan = $this->plan();
        $foreign = $this->payment($other, $plan);
        $foreignSubscription = $this->subscription($other, $plan);
        $wrongBeneficiary = $this->payment($student, $plan, ['subscription_id' => $foreignSubscription]);
        $this->actingAs($student, 'web')->getJson('/api/student/subscriptions')->assertOk()
            ->assertJsonPath('data.current', null)->assertJsonCount(0, 'data.history.data');
        $this->getJson('/api/student/payments')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/student/payments/'.$foreign)->assertNotFound();
        $this->getJson('/api/student/payments/'.$wrongBeneficiary)->assertNotFound();
    }

    public function test_subscription_balances_and_purchased_terms_survive_plan_edits_and_expiration(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $historical = $this->subscription($student, $plan, ['starts_at' => now()->subMonths(2), 'expires_at' => now()->subMonth()]);
        $current = $this->subscription($student, $plan);
        $payment = $this->payment($student, $plan, ['subscription_id' => $current, 'status' => 'succeeded', 'paid_at' => now()]);
        DB::table('subscription_plans')->where('id', $plan)->update(['duration_months' => 12, 'credits' => 900, 'price_jod' => 99]);
        $this->actingAs($student, 'web')->getJson('/api/student/subscriptions')->assertOk()
            ->assertJsonPath('data.current.id', $current)->assertJsonPath('data.current.credits_total', '10.50')
            ->assertJsonPath('data.current.credits_available', '7.15')->assertJsonPath('data.current.duration_months', 3)
            ->assertJsonPath('data.history.data.0.id', $historical)->assertJsonPath('data.history.data.0.status', 'expired')
            ->assertJsonPath('data.history.data.0.credits_available', null)->assertJsonPath('data.can_purchase', false);
        $this->getJson('/api/student/my-learning')->assertOk()->assertJsonPath('data.credits.credits_available', '7.15');
        $this->getJson('/api/student/payments/'.$payment)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.amount', '19.250')->assertJsonPath('data.duration_months', 3)
            ->assertJsonPath('data.credits_issued', '10.50')->assertJsonPath('data.refund_eligible', false)
            ->assertJsonMissingPath('data.transaction_reference')->assertJsonMissingPath('data.stripe_session_id');
        DB::table('subscriptions')->where('id', $current)->update(['credits_reserved' => 18]);
        $this->getJson('/api/student/subscriptions')->assertOk()->assertJsonPath('data.current.credits_consistent', false)
            ->assertJsonPath('data.current.credits_available', null);
        $this->assertDatabaseHas('subscriptions', ['id' => $current, 'credits_reserved' => 18]);
        $this->travel(4)->days();
        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->getJson('/api/student/subscriptions')->assertOk()->assertJsonPath('data.current.status', 'expired')
            ->assertJsonPath('data.current.credits_available', null)->assertJsonPath('data.can_purchase', true);
    }

    public function test_filtered_history_and_contextual_checkout_links_do_not_mutate_payments(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        for ($i = 0; $i < 11; $i++) $failed = $this->payment($student, $plan);
        $pending = $this->payment($student, $plan, ['status' => 'pending']);
        $this->actingAs($student, 'web')->getJson('/api/student/payments?status=failed')->assertOk()
            ->assertJsonCount(10, 'data')->assertJsonPath('data.0.id', $failed)->assertJsonPath('last_page', 2);
        $this->getJson('/api/student/payments?status=failed&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/student/subscriptions')->assertOk()->assertJsonPath('data.pending_payment.id', $pending)
            ->assertJsonPath('data.can_purchase', false);
        $this->getJson('/api/student/payments/'.$failed)->assertOk()->assertJsonPath('data.checkout_plan_id', null);
        $this->getJson('/api/student/payments/'.$pending)->assertOk()->assertJsonPath('data.checkout_plan_id', $plan)
            ->assertJsonPath('data.credits_issued', null);
        DB::table('payments')->where('id', $pending)->update(['status' => 'cancelled']);
        $this->getJson('/api/student/payments/'.$failed)->assertOk()->assertJsonPath('data.checkout_plan_id', $plan);
        $this->assertDatabaseCount('payments', 12);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    private function student(array $fields = []): User
    {
        return User::factory()->create($fields + ['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(24)]);
    }

    private function plan(): int
    {
        return DB::table('subscription_plans')->insertGetId(['name' => 'خطة', 'price_jod' => '19.250',
            'credits' => '10.50', 'duration_months' => 3]);
    }

    private function subscription(User $student, int $plan, array $rows = []): int
    {
        return DB::table('subscriptions')->insertGetId($rows + ['owner_id' => $student->id, 'plan_id' => $plan,
            'credits_total' => '10.50', 'credits_reserved' => '2.25', 'credits_used' => '1.10',
            'starts_at' => now()->subDay(), 'expires_at' => now()->addDays(3)]);
    }

    private function payment(User $student, int $plan, array $rows = []): int
    {
        return DB::table('payments')->insertGetId($rows + ['payer_id' => $student->id, 'plan_id' => $plan,
            'amount' => '19.250', 'currency' => 'JOD', 'status' => 'failed', 'checkout_child_id' => $student->id,
            'checkout_months' => 3, 'checkout_credits' => '10.50', 'transaction_reference' => 'stripe-checkout:'.Str::uuid(),
            'stripe_session_id' => 'cs_test_'.Str::random(24), 'created_at' => now()]);
    }
}
