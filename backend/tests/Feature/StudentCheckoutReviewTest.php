<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentCheckoutReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_independent_adult_is_payer_and_beneficiary_and_can_review_a_completed_booking(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(22)]);
        $other = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(22)]);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $plan = $this->plan();
        config(['stripe_checkout.secret' => 'sk_test_mock', 'stripe_checkout.webhook_secret' => 'whsec_fake', 'sanctum.stateful' => ['localhost:5173']]);
        Http::preventStrayRequests();
        $key = (string) Str::uuid();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => Http::response([
            'id' => 'cs_test_AdultFixture', 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/mock',
            'object' => 'checkout.session', 'mode' => 'payment', 'currency' => 'usd', 'amount_total' => 2821,
            'status' => 'open', 'metadata' => ['checkout_reference' => 'stripe-checkout:'.$key],
        ])]);
        $this->actingAs($student, 'web')->postJson('/api/subscription-purchase/checkout', ['plan_id' => $plan, 'request_id' => $key], ['Origin' => 'http://localhost:5173'])
            ->assertCreated();
        $this->assertDatabaseCount('subscriptions', 0);
        $payload = ['livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_AdultFixture', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'amount_total' => 2821, 'currency' => 'usd', 'metadata' => ['checkout_reference' => 'stripe-checkout:'.$key],
        ]]];
        $this->webhook($payload)->assertNoContent();
        $this->webhook($payload)->assertNoContent();
        $this->assertDatabaseHas('payments', ['payer_id' => $student->id, 'checkout_child_id' => $student->id, 'status' => 'succeeded']);
        $this->assertDatabaseHas('subscriptions', ['owner_id' => $student->id, 'status' => 'active']);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertSame(1, $student->notifications()->where('type', 'subscription.active')->count());
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => 'درس',
            'description' => 'اختبار', 'price_credits' => 3]);
        $booking = DB::table('bookings')->insertGetId(['student_id' => $student->id, 'booked_by_id' => $student->id,
            'lesson_id' => $lesson, 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addMinutes(30),
            'price_credits' => 0, 'status' => 'completed', 'is_trial' => true]);
        $this->actingAs($other, 'web')->postJson('/api/student/bookings/'.$booking.'/review', ['rating' => 5])->assertNotFound();
        $route = '/api/student/bookings/'.$booking.'/review';
        $this->actingAs($student, 'web')->postJson($route, ['rating' => 5])->assertCreated();
        $this->postJson($route, ['rating' => 5])->assertConflict();
        $this->assertDatabaseHas('reviews', ['booking_id' => $booking, 'teacher_id' => $teacher->id, 'reviewer_id' => $student->id]);
    }
    private function webhook(array $event)
    {
        $body = json_encode($event,JSON_THROW_ON_ERROR);
        $time = now()->timestamp;
        $signature = hash_hmac('sha256',$time.'.'.$body,'whsec_fake');
        return $this->call('POST','/api/stripe/checkout-webhook',[],[],[],[
            'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_STRIPE_SIGNATURE'=>"t={$time},v1={$signature}",
        ],$body);
    }

    private function plan(): int
    {
        return DB::table('subscription_plans')->insertGetId(['name'=>'خطة','price_jod'=>20,'credits'=>20]);
    }
}
