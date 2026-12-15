<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaidBookingTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'UTC'));
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $teacher->teacherProfile()->forceCreate(['approval_status' => 'approved']);
        $teacher->teacherAvailabilities()->create(['day_of_week' => 1, 'start_time' => '12:45:00', 'end_time' => '16:00:00']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1995-01-01']);
        $topic = DB::table('topics')->insertGetId(['name' => 'أحكام النون', 'level' => 'تأسيسي']);
        $title = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'الإظهار']);
        $offer = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic, 'curriculum_lesson_id' => $title,
            'title' => 'الإظهار', 'description' => 'وصف الدرس', 'duration_minutes' => 45, 'price_credits' => 6.25, 'status' => 'approved']);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'خطة', 'price_jod' => 10, 'credits' => 10]);
        $sub = DB::table('subscriptions')->insertGetId(['owner_id' => $student->id, 'plan_id' => $plan, 'credits_total' => 10,
            'starts_at' => now()->subDay(), 'expires_at' => now()->addMonth()]);
        return [$teacher, $student, $offer, $sub, ['teacher_id' => $teacher->id, 'lesson_id' => $offer, 'starts_at' => '2026-12-14T10:00:00.000Z']];
    }

    public function test_paid_receipt_flows_through_attendance_assessment_and_settlement(): void
    {
        $this->applyReceiptMigrationOnSqlite();
        [$teacher, $student, , $sub, $selection] = $this->fixture();
        $id = $this->actingAs($student, 'web')->postJson('/api/booking/confirm', $selection + [
            'request_id' => (string) Str::uuid(), 'expected_price' => '6.25',
            'expected_duration' => 45, 'subscription_id' => $sub,
        ], ['Origin' => 'http://localhost:5173'])->assertCreated()->json('data.id');
        $this->assertSame(1, $teacher->notifications()->where('type', 'booking.created')->count());
        $url = '/api/teacher/bookings/'.$id;
        $this->actingAs($teacher, 'web')->patchJson($url.'/confirm')->assertOk();
        $meeting = 'https://example.test/meeting';
        $this->patchJson($url.'/meeting', ['meeting_url' => $meeting])->assertOk();
        $this->travel(115)->minutes();
        $this->actingAs($student, 'web')->getJson('/api/student/bookings/'.$id)
            ->assertOk()->assertJsonPath('data.meeting_url', $meeting);
        $this->travel(51)->minutes();
        $this->actingAs($teacher, 'web')->patchJson($url.'/finish')->assertOk()
            ->assertJsonPath('data.status', 'awaiting_approval');
        $this->putJson($url.'/progress', [
            'understanding_level' => 'excellent', 'mastery_status' => 'mastered',
            'teacher_notes' => 'إتقان جيد', 'recommendations' => 'راجع الدرس.',
        ])->assertCreated();
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 6.25, 'credits_used' => 0]);
        $this->travel(24)->hours();
        $this->artisan('bookings:auto-complete')->assertSuccessful();
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 0, 'credits_used' => 6.25]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'web')->getJson('/api/admin/bookings')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.status', 'completed');
    }

    public function test_review_returns_exact_credits_and_is_read_only(): void
    {
        [$teacher, $student, $offer, $sub, $selection] = $this->fixture();
        $url = '/api/booking/review?'.http_build_query($selection);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($student, 'web')->getJson($url)->assertOk()->assertJsonPath('data.price', '6.25')
            ->assertJsonPath('data.duration', 45)->assertJsonPath('data.credits.subscription_id', $sub)
            ->assertJsonPath('data.credits.available', '10.00')->assertJsonPath('data.credits.remaining', '3.75')
            ->assertJsonMissingPath('data.teacher.email');
        DB::table('subscriptions')->where('id', $sub)->update(['credits_reserved' => 5]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.credits.status', 'insufficient_credits');
        DB::table('subscriptions')->where('id', $sub)->update(['expires_at' => now()->subMinute()]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.credits.status', 'no_subscription');
        foreach (['student_id=999', 'price_credits=0', 'trial=1'] as $field) $this->getJson($url.'&'.$field)->assertUnprocessable();
        foreach (['09:45:00.000Z', '12:45:00.000Z'] as $time) {
            $this->getJson('/api/booking/review?'.http_build_query(array_replace($selection, ['starts_at' => '2026-12-14T'.$time])))->assertConflict();
        }
        $this->getJson(str_replace('2026-12-14', '2027-01-14', $url))->assertConflict();
        DB::table('lessons')->where('id', $offer)->update(['status' => 'pending']);
        $this->getJson($url)->assertNotFound()->assertJsonPath('message', 'offer_unavailable');
        DB::table('users')->where('id', $teacher->id)->update(['status' => 'suspended']);
        $this->getJson($url)->assertNotFound()->assertJsonPath('message', 'teacher_unavailable');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_success_rechecks_ownership_and_excludes_private_data(): void
    {
        [, $student, $offer, $sub] = $this->fixture();
        $data = ['lesson_id' => $offer, 'student_id' => $student->id, 'booked_by_id' => $student->id,
            'subscription_id' => $sub, 'starts_at' => '2026-12-14 10:00:00', 'ends_at' => '2026-12-14 10:45:00',
            'price_credits' => 6.25, 'status' => 'reserved', 'meeting_url' => 'https://example.test/private'];
        $id = DB::table('bookings')->insertGetId($data);
        $trial = DB::table('bookings')->insertGetId(array_replace($data, ['is_trial' => true]));
        $this->getJson('/api/booking/'.$id)->assertUnauthorized();
        $other = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1995-01-01']);
        $this->actingAs($other, 'web')->getJson('/api/booking/'.$id)->assertNotFound();
        $this->actingAs($student, 'web')->getJson('/api/booking/'.$id)->assertOk()
            ->assertJsonPath('data.status', 'reserved')->assertJsonPath('data.duration', 45)
            ->assertJsonMissingPath('data.meeting_url')->assertJsonMissingPath('data.subscription_id');
        $this->getJson('/api/booking/'.$trial)->assertOk()->assertJsonPath('data.is_trial', true);
        $minor = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2011-01-01']);
        $this->actingAs($minor, 'web')->getJson('/api/booking/'.$id)->assertForbidden()->assertJsonPath('message', 'guardian_required');
    }

    public function test_confirmation_is_disabled_before_receipt_migration(): void
    {
        $this->assertFalse(Schema::hasColumn('bookings', 'paid_request_id'));
        [, $student, , $sub, $selection] = $this->fixture();
        $payload = $selection + ['expected_price' => '6.25', 'expected_duration' => 45, 'subscription_id' => $sub,
            'request_id' => (string) Str::uuid()];
        $this->actingAs($student, 'web')->getJson('/api/booking/review?'.http_build_query($selection))
            ->assertOk()->assertJsonPath('data.confirmation_enabled', false);
        $this->withSession([])->postJson('/api/booking/confirm', $payload, ['Origin' => 'http://localhost:5173'])->assertStatus(503)
            ->assertJsonPath('message', 'confirmation_unavailable');
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 0, 'credits_used' => 0]);
    }

    private function applyReceiptMigrationOnSqlite(): void
    {
        if (config('database.default') !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            $this->markTestSkipped('The migration in this test is restricted to in-memory SQLite.');
        }
        $this->artisan('migrate', ['--path' => 'database/pending-migrations/2026_12_14_000001_add_paid_request_receipt_to_bookings_table.php'])
            ->assertSuccessful();
    }

    public function test_paid_confirmation_revalidates_availability_and_credits_and_rolls_back_on_insert_failure(): void
    {
        $this->applyReceiptMigrationOnSqlite();
        [$teacher, $student, , $sub, $selection] = $this->fixture();
        $payload = $selection + ['expected_price' => '6.25', 'expected_duration' => 45, 'subscription_id' => $sub,
            'request_id' => (string) Str::uuid()];
        $this->actingAs($student, 'web')->withSession([]);
        $confirm = fn () => $this->postJson('/api/booking/confirm', $payload, ['Origin' => 'http://localhost:5173']);
        $teacher->teacherAvailabilities()->update(['start_time' => '14:00:00']);
        $confirm()->assertConflict();
        $teacher->teacherAvailabilities()->update(['start_time' => '12:45:00']);
        DB::table('subscriptions')->where('id', $sub)->update(['credits_total' => 5]);
        $confirm()->assertConflict()->assertJsonPath('message', 'insufficient_credits');
        DB::table('subscriptions')->where('id', $sub)->update(['credits_total' => 10]);
        \Illuminate\Support\Facades\Event::listen('eloquent.creating: '.\App\Models\Booking::class,
            fn () => throw new \RuntimeException('test insert failure'));
        $confirm()->assertServerError();
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 0, 'credits_used' => 0]);
    }

    public function test_trial_confirmation_has_no_credit_mutation_and_completion_consumes_entitlement(): void
    {
        $this->applyReceiptMigrationOnSqlite();
        [$teacher, $student, $offer, $sub, $selection] = $this->fixture();
        DB::table('lessons')->where('id', $offer)->update(['duration_minutes' => 30]);
        $this->actingAs($student, 'web')->withSession([]);
        $query = '/api/booking/trial/review?'.http_build_query($selection);
        $confirm = fn ($data) => $this->postJson('/api/booking/trial/confirm', $data, ['Origin' => 'http://localhost:5173']);
        $payload = $selection + ['request_id' => (string) Str::uuid()];
        $this->getJson($query)->assertConflict()->assertJsonPath('message', 'trial_not_offered');
        $teacher->teacherProfile()->update(['offers_free_trial' => true]);
        $this->getJson($query)->assertOk()->assertJsonPath('data.trial_eligible', true)->assertJsonMissingPath('data.credits');
        $confirm($payload + ['subscription_id' => $sub])->assertUnprocessable();
        $confirm($payload + ['expected_price' => '1.00'])->assertUnprocessable();
        $confirm(array_replace($payload, ['starts_at' => '2026-12-14T09:45:00.000Z']))->assertConflict();
        $confirm(array_replace($payload, ['starts_at' => '2027-01-14T10:00:00.000Z']))->assertConflict();
        $id = $confirm($payload)->assertCreated()->assertJsonPath('data.status', 'reserved')->json('data.id');
        $confirm($payload)->assertOk()->assertJsonPath('data.id', $id);
        $confirm(array_replace($payload, ['request_id' => (string) Str::uuid(), 'starts_at' => '2026-12-14T11:00:00.000Z']))
            ->assertConflict()->assertJsonPath('message', 'trial_active');
        $this->assertDatabaseHas('bookings', ['id' => $id, 'subscription_id' => null, 'price_credits' => 0, 'is_trial' => true]);
        $this->getJson('/api/booking/'.$id)->assertOk()->assertJsonPath('data.duration', 30);
        $bookings = app(\App\Services\BookingService::class);
        $bookings->cancel(\App\Models\Booking::findOrFail($id), $student->id, 'student', 'test');
        $second = $confirm(array_replace($payload, ['request_id' => (string) Str::uuid()]))->assertCreated()->json('data.id');
        $bookings->confirm(\App\Models\Booking::findOrFail($second));
        $this->travel(4)->hours();
        $bookings->markFinished(\App\Models\Booking::findOrFail($second));
        $this->travel(25)->hours();
        $bookings->complete(\App\Models\Booking::findOrFail($second));
        $this->assertSame('trial_completed', app(\App\Services\BookingSchedule::class)->trialStatus($student->id));
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 0, 'credits_used' => 0]);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([false])]
    #[\PHPUnit\Framework\Attributes\TestWith([true])]
    public function test_verification_is_required_for_new_bookings_without_consuming_a_slot_or_credits(bool $trial): void
    {
        $this->applyReceiptMigrationOnSqlite();
        [$teacher, $student, $offer, $sub, $selection] = $this->fixture();
        $student->forceFill(['email_verified_at' => null])->save();
        if ($trial) {
            $teacher->teacherProfile()->update(['offers_free_trial' => true]);
            DB::table('lessons')->where('id', $offer)->update(['duration_minutes' => 30]);
        }
        $headers = ['Origin' => 'http://localhost:5173'];
        $endpoint = '/api/booking'.($trial ? '/trial' : '');
        $payload = $selection + ['request_id' => (string) Str::uuid()] + ($trial
            ? [] : ['expected_price' => '6.25', 'expected_duration' => 45, 'subscription_id' => $sub]);
        $confirm = fn () => $this->postJson($endpoint.'/confirm', $payload, $headers);
        $this->getJson('/api/teacher-discovery/'.$teacher->id)->assertOk();
        $this->actingAs($student->fresh(), 'web')->withSession([]);
        $this->getJson($endpoint.'/review?'.http_build_query($selection))
            ->assertOk()->assertJsonPath('data.email_verified', false);
        $confirm()->assertForbidden()->assertJsonPath('message', 'email_required');
        // The account endpoint also accepts an independent adult booking for themselves.
        $legacy = ['lesson_id' => $offer, 'starts_at' => '2026-12-14T10:00:00+00:00', 'trial' => $trial]
            + ($trial ? [] : ['subscription_id' => $sub]);
        $this->postJson('/api/account/students/'.$student->id.'/bookings', $legacy, $headers)
            ->assertForbidden()->assertJsonPath('message', 'email_required');
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 0, 'credits_used' => 0]);
        $this->assertDatabaseMissing('notifications', ['type' => 'booking.created', 'notifiable_id' => $teacher->id]);
        $this->assertSame('eligible', app(\App\Services\BookingSchedule::class)->trialStatus($student->id));

        $link = URL::temporarySignedRoute('public.email.verify', now()->addHour(),
            ['id' => $student->id, 'hash' => sha1($student->email)]);
        $this->get($link)->assertRedirectContains('result=verified');
        $this->assertDatabaseCount('bookings', 0);
        $this->actingAs($student->fresh(), 'web')->withSession([]);
        $this->getJson($endpoint.'/review?'.http_build_query($selection))
            ->assertOk()->assertJsonPath('data.email_verified', true);
        $id = $confirm()->assertCreated()->json('data.id');
        $confirm()->assertOk()->assertJsonPath('data.id', $id);
        // Losing verification must not prevent reading a previously issued receipt.
        $student->refresh()->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($student, 'web')->withSession([]);
        $confirm()->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => $trial ? 0 : 6.25, 'credits_used' => 0]);
    }
}
