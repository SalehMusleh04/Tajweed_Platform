<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherBookingsTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/teacher/bookings';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_booking_reads_and_writes_require_teacher_ownership(): void
    {
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'first_name' => 'سارة']);
        $own = $this->book($teacher, $student, 'تجويد', '2026-12-10 21:00:00', '2026-12-10 21:30:00');
        $foreign = $this->book($other, $student, 'تلاوة', '2026-12-10 21:00:00', '2026-12-10 21:30:00');
        $this->getJson(self::ROOT)->assertUnauthorized();
        foreach (['student', 'parent', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'status' => 'active']), 'web')
                ->getJson(self::ROOT)->assertForbidden();
        }
        $this->actingAs($teacher, 'web');
        $this->getJson(self::ROOT.'?date=2026-12-11&search='.urlencode('سارة').'&teacher_id='.$other->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own);
        $this->getJson(self::ROOT.'?date=2026-12-10')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ROOT.'?search='.urlencode('تلاوة'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ROOT.'?status=invalid')->assertUnprocessable();
        $data = $this->getJson(self::ROOT.'/'.$own)->assertOk()->json('data');
        $this->assertSame($student->only(['first_name', 'last_name']), $data['student']);
        $this->assertArrayNotHasKey('subscription_id', $data);
        $this->getJson(self::ROOT.'/'.$foreign)->assertNotFound();
        foreach (['meeting', 'finish', 'cancel', 'no-show'] as $action) {
            $this->patchJson(self::ROOT.'/'.$foreign.'/'.$action)->assertNotFound();
        }
        $this->deleteJson(self::ROOT.'/'.$foreign)->assertStatus(405);
        $this->actingAs($other, 'web')->getJson(self::ROOT.'/'.$foreign)->assertOk();
    }

    public function test_booking_actions_enforce_timing_and_settle_credits_once(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 10)->setTime(12, 0));
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student']);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'Plan', 'price_jod' => 10, 'credits' => 9]);
        $subscription = DB::table('subscriptions')->insertGetId([
            'owner_id' => $student->id, 'plan_id' => $plan, 'credits_total' => 9,
            'credits_reserved' => 6, 'starts_at' => '2026-12-01', 'expires_at' => '2027-01-01',
        ]);
        $future = self::ROOT.'/'.$this->book($teacher, $student, 'Future', '2026-12-10 13:00:00', '2026-12-10 13:30:00', $subscription);
        $late = self::ROOT.'/'.$this->book($teacher, $student, 'Started', '2026-12-10 11:46:00', '2026-12-10 12:20:00', $subscription);
        $ended = self::ROOT.'/'.$this->book($teacher, $student, 'Ended', '2026-12-10 11:00:00', '2026-12-10 12:00:00', $subscription);

        $this->actingAs($teacher, 'web');
        $this->patchJson($future.'/meeting', ['meeting_url' => 'file:///etc/passwd'])->assertUnprocessable();
        $this->patchJson($future.'/meeting', ['meeting_url' => ' https://example.test/meeting '])->assertOk()
            ->assertJsonPath('data.meeting_url', 'https://example.test/meeting');
        $this->patchJson($future.'/cancel', ['reason' => ' '])->assertUnprocessable();
        $this->patchJson($future.'/cancel', ['reason' => 'سبب', 'responsible_party' => 'student'])->assertUnprocessable();
        $this->patchJson($future.'/cancel', ['reason' => ' تعذّر الحضور '])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancellation_reason', 'تعذّر الحضور');
        $this->patchJson($future.'/cancel', ['reason' => 'سبب'])->assertConflict();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 4, 'credits_used' => 0]);

        $this->patchJson($late.'/finish')->assertConflict();
        $this->patchJson($late.'/no-show')->assertConflict();
        $this->travel(1)->minutes();
        $this->patchJson($late.'/no-show', ['party' => 'teacher'])->assertUnprocessable();
        $this->patchJson($late.'/no-show')->assertOk()
            ->assertJsonPath('data.status', 'no_show')->assertJsonPath('data.no_show_party', 'student');
        $this->patchJson($late.'/no-show')->assertConflict();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 2, 'credits_used' => 2]);

        $this->patchJson($ended.'/meeting', ['meeting_url' => 'https://example.test/meeting'])->assertConflict();
        $this->patchJson($ended.'/finish')->assertOk()->assertJsonPath('data.status', 'awaiting_approval');
        $this->patchJson($ended.'/finish')->assertConflict();
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 2, 'credits_used' => 2]);
        $this->travel(24)->hours();
        $this->artisan('bookings:auto-complete')->assertSuccessful();
        $this->getJson($ended)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 0, 'credits_used' => 4]);
    }

    private function book(User $teacher, User $student, string $title, string $start, string $end, ?int $subscription = null): int
    {
        $topic = DB::table('topics')->insertGetId(['name' => $title, 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => $title, 'description' => 'Test lesson', 'price_credits' => 2,
        ]);
        return DB::table('bookings')->insertGetId([
            'booked_by_id' => $student->id, 'student_id' => $student->id, 'lesson_id' => $lesson,
            'subscription_id' => $subscription, 'status' => 'confirmed', 'price_credits' => 2,
            'starts_at' => $start, 'ends_at' => $end,
        ]);
    }
}
