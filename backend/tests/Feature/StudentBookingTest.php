<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentBookingTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/student/bookings';

    public function test_categories_paginate_and_authorize_meeting_and_credits(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'parent']), 'web')->getJson(self::API)->assertForbidden();
        [$student, $offer, $subscription] = $this->fixture();
        $near = $this->booking($student, $offer, 0, 'confirmed', $subscription, [
            'starts_at' => now()->addMinutes(5), 'ends_at' => now()->addMinutes(35), 'meeting_url' => 'https://example.test/private',
        ]);
        $trial = $this->booking($student, $offer, 1, 'reserved', null);
        $noShow = $this->booking($student, $offer, -2, 'no_show', $subscription);
        $this->booking($student, $offer, -3, 'disputed', $subscription);
        $this->booking($student, $offer, -4, 'completed', $subscription);
        $this->booking($student, $offer, 8, 'cancelled', $subscription);
        $foreign = $this->booking($this->student(), $offer, 9, 'reserved', null);
        for ($i = 2; $i <= 8; $i++) $this->booking($student, $offer, $i, 'reserved', $subscription);
        $this->actingAs($student, 'web')->getJson(self::API)->assertOk()->assertJsonCount(8, 'data')
            ->assertJsonPath('data.0.id', $near)->assertJsonPath('data.1.id', $trial)->assertJsonPath('last_page', 2)
            ->assertJsonMissingPath('data.0.meeting_url')->assertJsonMissingPath('data.0.credits');
        $this->getJson(self::API.'?page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API.'?kind=trial')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_trial', true);
        $this->getJson(self::API.'?category=completed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API.'?category=cancelled')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API.'?category=all&page=2')->assertOk()->assertJsonFragment(['id' => $noShow]);
        $this->getJson(self::API.'/'.$near)->assertOk()->assertJsonPath('data.meeting_url', 'https://example.test/private')
            ->assertJsonPath('data.actions.cancel', true)->assertJsonPath('data.actions.reschedule', false)
            ->assertJsonPath('data.credits.reserved', '4.00')->assertJsonMissingPath('data.cancellation_reason');
        $this->getJson(self::API.'/'.$trial)->assertOk()->assertJsonPath('data.meeting_url', null)->assertJsonMissingPath('data.credits');
        $this->getJson(self::API.'/'.$foreign)->assertNotFound();
        $this->patchJson(self::API.'/'.$foreign.'/dispute')->assertNotFound();
        $minor = $this->student(['date_of_birth' => '2012-01-01']);
        $minorBooking = $this->booking($minor, $offer, 1, 'reserved', null);
        $this->actingAs($minor, 'web')->getJson(self::API.'/'.$minorBooking)->assertOk()
            ->assertJsonMissingPath('data.credits')->assertJsonPath('data.actions.cancel', false);
        $this->patchJson(self::API.'/'.$minorBooking.'/dispute')->assertForbidden();
    }

    public function test_late_cancel_settles_once_and_trial_cancellation_restores_eligibility(): void
    {
        [$student, $offer, $subscription] = $this->fixture();
        $id = $this->booking($student, $offer, 0, 'reserved', $subscription);
        $this->actingAs($student, 'web');
        $url = self::API.'/'.$id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.cancellation_penalty', '4.00');
        $data = ['reason' => 'تغيير الخطة', 'expected_start' => $this->date($id), 'expected_penalty' => '4.00'];
        $this->patchJson($url.'/cancel', [...$data, 'expected_penalty' => '0.00'])->assertConflict()->assertJsonPath('message', 'booking_changed');
        $this->patchJson($url.'/cancel', $data)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->patchJson($url.'/cancel', $data)->assertConflict();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 0, 'credits_used' => 4]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.credits.settled', '4.00')->assertJsonPath('data.credits.returned', '0.00');
        $trial = $this->booking($student, $offer, 1, 'reserved', null);
        $this->patchJson(self::API.'/'.$trial.'/cancel', ['reason' => 'موعد آخر', 'expected_start' => $this->date($trial)])->assertOk();
        $this->assertTrue(app(\App\Services\BookingSchedule::class)->hasTrialEntitlement($student->id));
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 0, 'credits_used' => 4]);
    }

    public function test_rescheduling_checks_conflicts_window_and_stale_requests(): void
    {
        [$student, $offer, $subscription] = $this->fixture();
        $id = $this->booking($student, $offer, 1, 'confirmed', $subscription, ['meeting_url' => 'https://example.test/private']);
        $url = self::API.'/'.$id;
        $original = $this->date($id);
        $teacherBusy = $this->booking($this->student(), $offer, 2, 'confirmed', null);
        [, $otherOffer] = $this->fixture();
        $studentBusy = $this->booking($student, $otherOffer, 3, 'confirmed', null);
        $this->actingAs($student, 'web')->getJson($url)->assertOk()->assertJsonPath('data.actions.reschedule', true);
        $week = now('Asia/Amman')->toDateString();
        $slots = $this->getJson($url.'/reschedule-options?week='.$week)->assertOk()->json('data');
        $this->assertNotEmpty($slots);
        $this->assertNotContains($original, array_column($slots, 'starts_at'));
        foreach ([$this->date($teacherBusy), $this->date($studentBusy), now()->addHour()->toISOString(), now()->addDays(31)->toISOString()] as $start) {
            $this->patchJson($url.'/reschedule', ['starts_at' => $start, 'expected_start' => $original])->assertConflict();
            $this->assertSame($original, $this->date($id));
        }
        $start = now()->addDays(4)->toISOString();
        $this->patchJson($url.'/reschedule', ['starts_at' => $start, 'expected_start' => $original])->assertOk()
            ->assertJsonPath('data.status', 'reserved');
        $this->patchJson($url.'/reschedule', ['starts_at' => now()->addDays(5)->toISOString(), 'expected_start' => $original])
            ->assertConflict()->assertJsonPath('message', 'booking_changed');
        $this->assertSame($start, $this->date($id));
        $this->assertDatabaseHas('bookings', ['id' => $id, 'lesson_id' => $offer, 'price_credits' => 4, 'meeting_url' => null]);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 4, 'credits_used' => 0]);
    }

    public function test_dispute_window_and_rollback(): void
    {
        [$student, $offer, $subscription] = $this->fixture();
        $this->actingAs($student, 'web');
        $old = $this->booking($student, $offer, -2, 'awaiting_approval', null, ['teacher_confirmed_at' => now()->subHours(25)]);
        $active = $this->booking($student, $offer, -1, 'awaiting_approval', null, ['teacher_confirmed_at' => now()->subHour()]);
        $this->patchJson(self::API.'/'.$old.'/dispute')->assertConflict();
        $this->patchJson(self::API.'/'.$active.'/dispute')->assertOk()->assertJsonPath('data.status', 'disputed');
        $this->patchJson(self::API.'/'.$active.'/dispute')->assertConflict();
        $this->patchJson(self::API.'/'.$active.'/complete')->assertNotFound();
        $id = $this->booking($student, $offer, 0, 'reserved', $subscription);
        Booking::updating(fn () => throw new \RuntimeException('Test write failure'));
        $this->patchJson(self::API.'/'.$id.'/cancel', ['reason' => 'اختبار', 'expected_start' => $this->date($id), 'expected_penalty' => 4])
            ->assertServerError();
        $this->assertDatabaseHas('bookings', ['id' => $id, 'status' => 'reserved']);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 4, 'credits_used' => 0]);
    }

    public function test_student_reviews_are_scoped_and_use_existing_completion_rules(): void
    {
        [$student, $offer] = $this->fixture();
        $other = $this->student();
        $minor = $this->student(['date_of_birth' => '2012-01-01']);
        $booking = $this->booking($student, $offer, -1, 'completed', null, ['completed_at' => now()->subHour()]);
        $unresolved = $this->booking($student, $offer, -2, 'awaiting_approval', null);
        $foreign = $this->booking($other, $offer, -3, 'completed', null);
        $minorBooking = $this->booking($minor, $offer, -4, 'completed', null);
        $submit = fn (User $actor, int $id, array $data = ['rating' => 5]) =>
            $this->postJson("/api/account/students/{$actor->id}/bookings/{$id}/review", $data);

        $this->getJson('/api/student/reviews')->assertUnauthorized();
        $this->actingAs($student, 'web');
        foreach ([$booking, $foreign, 999999] as $target) {
            $student->notifications()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'booking.completed',
                'data' => ['title' => 'درس مكتمل', 'message' => 'https://private.example.test/meeting',
                    'url' => 'https://outside.example.test', 'entity' => 'booking', 'entity_id' => $target],
            ]);
        }
        $notices = collect($this->getJson('/api/notifications')->assertOk()->json('data'))->pluck('data')->keyBy('entity_id');
        $this->assertTrue($notices[$booking]['can_review']);
        $this->assertFalse($notices[$foreign]['can_review']);
        $this->assertFalse($notices[999999]['can_review']);
        $this->assertSame('…', $notices[$booking]['message']);
        $this->assertArrayNotHasKey('url', $notices[$booking]);
        $this->getJson('/api/student/bookings/'.$foreign)->assertNotFound();
        $this->getJson('/api/student/bookings/999999')->assertNotFound();
        $submit($student, $foreign)->assertNotFound();
        $submit($student, $unresolved)->assertConflict();
        $submit($student, $booking, ['rating' => 6])->assertUnprocessable()->assertJsonValidationErrors('rating');
        $submit($student, $booking, ['rating' => 5, 'comment' => str_repeat('x', 3001)])
            ->assertUnprocessable()->assertJsonValidationErrors('comment');
        $teacher = (int) DB::table('lessons')->where('id', $offer)->value('teacher_id');
        $submit($student, $booking, ['rating' => 5, 'comment' => '  Helpful lesson  ', 'teacher_id' => $other->id])
            ->assertCreated()->assertJsonPath('data.teacher_id', $teacher);
        $submit($student, $booking)->assertConflict();
        $this->getJson('/api/student/bookings/'.$booking)->assertOk()->assertJsonPath('data.actions.review', false)
            ->assertJsonPath('data.review_submitted', true);
        $this->getJson('/api/student/reviews')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.comment', 'Helpful lesson')->assertJsonPath('data.0.booking.id', $booking)
            ->assertJsonMissingPath('data.0.booking.student_id');
        $this->getJson('/api/student/reviews?page=2')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/teacher-discovery/'.$teacher.'/reviews')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($other, 'web')->getJson('/api/student/reviews')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($minor, 'web');
        $submit($minor, $minorBooking)->assertForbidden();
        $this->getJson('/api/student/reviews')->assertForbidden();
    }

    private function fixture(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'UTC'));
        $student = $this->student();
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $teacher->teacherProfile()->forceCreate(['approval_status' => 'approved', 'offers_free_trial' => true]);
        for ($day = 0; $day < 7; $day++) {
            $teacher->teacherAvailabilities()->create(['day_of_week' => $day, 'start_time' => '00:00:00', 'end_time' => '23:59:00']);
        }
        $topic = DB::table('topics')->insertGetId(['name' => fake()->unique()->uuid(), 'level' => 'تأسيسي']);
        $title = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'الإظهار']);
        $offer = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic, 'curriculum_lesson_id' => $title,
            'title' => 'درس', 'description' => 'وصف', 'duration_minutes' => 30, 'price_credits' => 4, 'status' => 'approved']);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'خطة', 'price_jod' => 10, 'credits' => 20]);
        $subscription = DB::table('subscriptions')->insertGetId(['owner_id' => $student->id, 'plan_id' => $plan,
            'credits_total' => 20, 'credits_reserved' => 4, 'starts_at' => now()->subDay(), 'expires_at' => now()->addMonth()]);
        return [$student, $offer, $subscription];
    }

    private function student(array $fields = []): User
    {
        return User::factory()->create($fields + ['role' => 'student', 'status' => 'active', 'date_of_birth' => '1996-01-01']);
    }

    private function booking(User $student, int $offer, int $days, string $status, ?int $subscription, array $fields = []): int
    {
        $start = now()->addDays($days)->addHours($days === 0 ? 4 : 0);
        return DB::table('bookings')->insertGetId($fields + ['student_id' => $student->id, 'booked_by_id' => $student->id,
            'lesson_id' => $offer, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30),
            'subscription_id' => $subscription, 'status' => $status, 'is_trial' => $subscription === null,
            'price_credits' => $subscription === null ? 0 : 4]);
    }

    private function date(int $id): string
    {
        return Booking::findOrFail($id)->starts_at->toISOString();
    }
}
