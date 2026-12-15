<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class FamilyBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_reuses_pending_attempt_and_activates_only_for_verified_payment(): void
    {
        [$parent,$child] = $this->family();
        [, $foreign] = $this->family();
        $plan = $this->plan();
        config(['stripe_checkout.secret'=>'sk_test_mock','stripe_checkout.webhook_secret'=>'whsec_fake']);
        Http::preventStrayRequests();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions*'=>Http::response([
            'id'=>'cs_test_Fixture01','livemode'=>false,'url'=>'https://checkout.stripe.com/c/pay/mock',
        ])]);
        $this->actingAs($parent,'web');
        $key = (string) Str::uuid();
        $input = ['plan_id'=>$plan,'request_id'=>$key];
        $this->postJson($this->path($foreign).'/checkout',$input)->assertNotFound();
        $this->postJson($this->path($child).'/checkout',[...$input,'amount'=>1])->assertUnprocessable();
        $first = $this->postJson($this->path($child).'/checkout',$input)->assertCreated()->json('data.payment_id');
        $this->postJson($this->path($child).'/checkout',$input)->assertCreated()->assertJsonPath('data.payment_id',$first);
        $this->postJson($this->path($child).'/checkout',[...$input,'request_id'=>(string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('subscriptions',0);
        $this->assertDatabaseHas('payments',['id'=>$first,'payer_id'=>$parent->id,'checkout_child_id'=>$child->id,'status'=>'pending']);
        $decline = ['id'=>'evt_fixture_declined','livemode'=>false,'type'=>'payment_intent.payment_failed','data'=>['object'=>[
            'object'=>'payment_intent','currency'=>'jod','amount'=>20000,'metadata'=>['checkout_reference'=>'stripe-checkout:'.$key],
        ]]];
        $this->webhook($decline)->assertNoContent();
        $this->webhook($decline)->assertNoContent();
        $this->assertSame(1,$parent->notifications()->where('type','payment.failed')->count());
        $this->assertDatabaseHas('payments',['id'=>$first,'status'=>'pending']);
        $payload = ['livemode'=>false,'type'=>'checkout.session.completed','data'=>['object'=>[
            'id'=>'cs_test_Fixture01','object'=>'checkout.session','mode'=>'payment','payment_status'=>'paid',
            'amount_total'=>20000,'currency'=>'jod','metadata'=>['checkout_reference'=>'stripe-checkout:'.$key],
        ]]];
        $this->postJson('/api/stripe/checkout-webhook',$payload)->assertBadRequest();
        $this->webhook([...$payload,'livemode'=>true])->assertBadRequest();
        $this->webhook($payload)->assertNoContent();
        $this->webhook($payload)->assertNoContent();
        $this->assertDatabaseCount('subscriptions',1);
        $this->assertDatabaseHas('subscriptions',['owner_id'=>$child->id,'credits_total'=>'20.00','status'=>'active']);
        $this->assertDatabaseHas('payments',['id'=>$first,'payer_id'=>$parent->id,'status'=>'succeeded']);
        $this->assertSame(1,$parent->notifications()->where('type','payment.succeeded')->count());
        $this->assertSame(1,$parent->notifications()->where('type','subscription.active')->count());
        $this->assertFalse($child->notifications()->where('type','subscription.active')->exists());
    }

    public function test_booking_reserves_child_credits_checks_conflicts_and_settles_once(): void
    {
        $this->travelTo(now('UTC')->setTime(8,0));
        [$parent,$child] = $this->family();
        [, $foreign] = $this->family();
        $teacher = User::factory()->create(['role'=>'teacher','status'=>'active']);
        $teacher->teacherProfile()->forceCreate(['approval_status'=>'approved','offers_free_trial'=>true]);
        $topic = DB::table('topics')->insertGetId(['name'=>'موضوع','level'=>'تأسيسي']);
        $curriculum = DB::table('curriculum_lessons')->insertGetId(['topic_id'=>$topic,'title'=>'عنوان']);
        $lesson = DB::table('lessons')->insertGetId(['teacher_id'=>$teacher->id,'topic_id'=>$topic,'curriculum_lesson_id'=>$curriculum,
            'title'=>'عنوان','description'=>'تطبيق','price_credits'=>4,'status'=>'approved','duration_minutes'=>30]);
        for ($day=0;$day<7;$day++) {
            $teacher->teacherAvailabilities()->create(['day_of_week'=>$day,'start_time'=>'00:00:00','end_time'=>'23:59:00']);
        }
        $plan = $this->plan();
        $subscription = $this->subscription($child,$plan,7);
        $otherSub = $this->subscription($foreign,$plan,20);
        $expired = $this->subscription($child,$plan,20);
        DB::table('subscriptions')->where('id',$expired)->update(['expires_at'=>now()->subMinute()]);
        $start = now()->addHours(7);
        $input = ['lesson_id'=>$lesson,'starts_at'=>$start->format('Y-m-d\TH:i:sP'),'trial'=>false,'subscription_id'=>$subscription];
        $this->actingAs($parent,'web');
        $path=$this->path($child).'/bookings';
        $this->postJson($path,[...$input,'subscription_id'=>$otherSub])->assertNotFound();
        $this->postJson($path,[...$input,'subscription_id'=>$expired])->assertConflict();
        $this->postJson($path,[...$input,'starts_at'=>now()->addHour()->format('Y-m-d\TH:i:sP')])->assertConflict();
        $this->postJson($path,[...$input,'starts_at'=>now()->addDays(31)->format('Y-m-d\TH:i:sP')])->assertConflict();
        DB::table('curriculum_lessons')->where('id',$curriculum)->update(['is_active'=>false]);
        $this->postJson($path,$input)->assertNotFound();
        DB::table('curriculum_lessons')->where('id',$curriculum)->update(['is_active'=>true]);
        $id=$this->postJson($path,$input)->assertCreated()->assertJsonPath('data.booked_by_id',$parent->id)->json('data.id');
        $this->assertDatabaseHas('subscriptions',['id'=>$subscription,'credits_reserved'=>4]);
        $this->postJson($path,$input)->assertConflict();
        $this->postJson($path,[...$input,'starts_at'=>$start->copy()->addHour()->format('Y-m-d\TH:i:sP')])->assertConflict();
        $this->patchJson($path.'/'.$id.'/reschedule',['starts_at'=>now()->addHour()->format('Y-m-d\TH:i:sP')])->assertConflict();
        $this->assertSame($start->timestamp,Booking::findOrFail($id)->starts_at->timestamp);
        $this->patchJson($path.'/'.$id.'/reschedule',['starts_at'=>$start->copy()->addHours(2)->format('Y-m-d\TH:i:sP')])->assertOk();
        $this->patchJson($path.'/'.$id.'/cancel',['reason'=>'سبب اختبار'])->assertOk();
        $this->patchJson($path.'/'.$id.'/cancel',['reason'=>'تكرار'])->assertConflict();
        $this->assertDatabaseHas('subscriptions',['id'=>$subscription,'credits_reserved'=>0,'credits_used'=>0]);
        $trial = ['lesson_id'=>$lesson,'starts_at'=>$start->format('Y-m-d\TH:i:sP'),'trial'=>true];
        $trialId=$this->postJson($path,$trial)->assertCreated()->assertJsonPath('data.price_credits','0.00')->json('data.id');
        $this->postJson($path,[...$trial,'starts_at'=>$start->copy()->addHour()->format('Y-m-d\TH:i:sP')])->assertConflict();
        $this->postJson($path.'/'.$trialId.'/review',['rating'=>5])->assertConflict();
        $this->actingAs($teacher,'web')->patchJson('/api/teacher/bookings/'.$trialId.'/confirm')->assertOk();
        $this->travel(8)->hours();
        $this->patchJson('/api/teacher/bookings/'.$trialId.'/finish')->assertOk();
        $this->travel(25)->hours();
        app(\App\Services\BookingService::class)->complete(Booking::findOrFail($trialId));
        $this->actingAs($parent,'web')->postJson($path.'/'.$trialId.'/review',['rating'=>5])->assertCreated();
        $this->postJson($path.'/'.$trialId.'/review',['rating'=>5])->assertConflict();
        $this->postJson($path,[...$trial,'starts_at'=>now()->addHours(3)->format('Y-m-d\TH:i:sP')])->assertConflict();
        $this->assertDatabaseHas('reviews',['booking_id'=>$trialId,'reviewer_id'=>$parent->id,'teacher_id'=>$teacher->id]);
    }

    public function test_independent_minor_and_child_mode_have_no_financial_routes(): void
    {
        $minor = User::factory()->create(['role'=>'student','status'=>'active','date_of_birth'=>now()->subYears(16)]);
        $this->actingAs($minor,'web')->getJson($this->path($minor).'/subscriptions')->assertForbidden();
        [$parent,$child] = $this->family();
        $child->child_access_version = (string) Str::uuid();
        $child->save();
        config(['sanctum.stateful'=>['localhost:5173']]);
        $this->actingAs($parent,'web')->withSession(['managed_child'=>['id'=>$child->id,'version'=>$child->child_access_version]]);
        $headers=['Origin'=>'http://localhost:5173'];
        $this->getJson($this->path($child).'/subscriptions',$headers)->assertForbidden();
        $this->getJson($this->path($child).'/payments',$headers)->assertForbidden();
        $this->postJson($this->path($child).'/bookings',[],$headers)->assertForbidden();
        $this->getJson('/api/account/family-mode/notifications',$headers)->assertOk()->assertJsonPath('meta.unread_count',0);
    }

    public function test_independent_adult_is_payer_and_beneficiary_and_can_review_a_completed_booking(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(22)]);
        $other = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(22)]);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $plan = $this->plan();
        config(['stripe_checkout.secret' => 'sk_test_mock', 'stripe_checkout.webhook_secret' => 'whsec_fake']);
        Http::preventStrayRequests();
        $key = (string) Str::uuid();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => Http::response([
            'id' => 'cs_test_AdultFixture', 'livemode' => false, 'url' => 'https://checkout.stripe.com/c/pay/mock',
            'object' => 'checkout.session', 'mode' => 'payment', 'currency' => 'jod', 'amount_total' => 20000,
            'status' => 'open', 'metadata' => ['checkout_reference' => 'stripe-checkout:'.$key],
        ])]);
        $this->actingAs($student, 'web')->postJson($this->path($student).'/checkout', ['plan_id' => $plan, 'request_id' => $key])
            ->assertCreated();
        $this->assertDatabaseCount('subscriptions', 0);
        $payload = ['livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_AdultFixture', 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'amount_total' => 20000, 'currency' => 'jod', 'metadata' => ['checkout_reference' => 'stripe-checkout:'.$key],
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
        $this->actingAs($other, 'web')->postJson($this->path($other).'/bookings/'.$booking.'/review', ['rating' => 5])->assertNotFound();
        $route = $this->path($student).'/bookings/'.$booking.'/review';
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

    private function path(User $child): string
    {
        return '/api/account/students/'.$child->id;
    }

    private function family(): array
    {
        $parent=User::factory()->create(['role'=>'parent','status'=>'active','verification_status'=>'approved']);
        $child=User::factory()->create(['role'=>'student','status'=>'active','email'=>null,'password'=>null,'parent_id'=>$parent->id,
            'date_of_birth'=>now()->subYears(8)->toDateString()]);
        return [$parent,$child];
    }

    private function plan(): int
    {
        return DB::table('subscription_plans')->insertGetId(['name'=>'خطة','price_jod'=>20,'credits'=>20]);
    }

    private function subscription(User $child,int $plan,int $credits): int
    {
        return DB::table('subscriptions')->insertGetId(['owner_id'=>$child->id,'plan_id'=>$plan,'credits_total'=>$credits,
            'starts_at'=>now()->subDay(),'expires_at'=>now()->addMonth()]);
    }
}
