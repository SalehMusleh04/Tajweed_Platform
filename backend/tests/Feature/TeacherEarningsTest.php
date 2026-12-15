<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherEarningsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/teacher/earnings';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_routes_require_active_teacher_and_allow_only_reads(): void
    {
        foreach ([self::PATH, self::PATH.'/bookings'] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }
        foreach (['student', 'parent', 'admin', 'teacher'] as $role) {
            $this->actingAs(User::factory()->create([
                'role' => $role, 'status' => $role === 'teacher' ? 'suspended' : 'active',
            ]), 'web')->getJson(self::PATH.'/bookings')->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'teacher', 'status' => 'active']), 'web');
        $this->postJson(self::PATH.'/bookings')->assertStatus(405);
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.total_teacher_earnings', '0.000')
            ->assertJsonPath('data.is_complete', true);
    }

    public function test_earnings_and_booking_amounts_share_rounding_eligibility_and_ownership(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 11)->startOfDay());
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'Plan', 'price_jod' => 10, 'credits' => 3]);
        $subscription = DB::table('subscriptions')->insertGetId([
            'owner_id' => $student->id, 'plan_id' => $plan, 'credits_total' => 3,
            'starts_at' => '2026-11-01', 'expires_at' => '2027-01-01',
        ]);
        DB::table('payments')->insert([
            'payer_id' => $student->id, 'plan_id' => $plan, 'subscription_id' => $subscription,
            'amount' => 10, 'status' => 'succeeded',
        ]);
        $lesson = $this->lesson($teacher, $topic, 'درس المعلّم');
        $foreignLesson = $this->lesson($other, $topic, 'درس خاص');
        $paid = $this->booking($student, $lesson, $subscription, ['starts_at' => '2026-11-30 21:00:00']);
        $this->booking($student, $lesson, $subscription, ['starts_at' => '2026-11-30 20:59:59']);
        $this->booking($student, $lesson, $subscription, ['status' => 'cancelled', 'cancellation_penalty_credits' => '0.50']);
        $this->booking($student, $lesson, $subscription, ['status' => 'no_show', 'no_show_party' => 'student']);
        $unpriced = $this->booking($student, $lesson, null);
        $this->booking($student, $foreignLesson, $subscription);
        foreach ([
            ['is_trial' => true], ['status' => 'cancelled'], ['status' => 'no_show', 'no_show_party' => 'teacher'],
            ['status' => 'awaiting_approval'], ['status' => 'disputed'],
        ] as $overrides) {
            $this->booking($student, $lesson, $subscription, $overrides);
        }

        $this->actingAs($teacher, 'web');
        $this->getJson(self::PATH.'?teacher_id='.$other->id)->assertOk()
            ->assertJsonPath('data.total_revenue', '11.666')
            ->assertJsonPath('data.total_teacher_earnings', '10.500')
            ->assertJsonPath('data.total_platform_earnings', '1.166')
            ->assertJsonPath('data.current_month.teacher_earnings', '7.500')
            ->assertJsonPath('data.current_month.is_complete', false)
            ->assertJsonPath('data.is_complete', false);
        $this->getJson(self::PATH.'/bookings?date_from=2026-12-01&date_to=2026-12-01&teacher_id='.$other->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $paid)
            ->assertJsonPath('data.0.amounts', ['revenue' => '3.333', 'teacher_earnings' => '3.000', 'platform_earnings' => '0.333']);
        $result = $this->getJson(self::PATH.'/bookings?date_from=2026-12-11')->assertOk()
            ->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.id', $unpriced)->assertJsonPath('data.0.amounts', null);
        $this->assertArrayNotHasKey('subscription_id', $result->json('data.0'));
        $this->getJson(self::PATH.'/bookings?date_from=2026-12-11&date_to=2026-12-01')->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
        $this->actingAs($other, 'web')->getJson(self::PATH.'/bookings')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.lesson', 'درس خاص');
    }

    private function lesson(User $teacher, int $topic, string $title): int
    {
        return DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => $title,
            'description' => 'Test lesson', 'price_credits' => 1,
        ]);
    }

    private function booking(User $student, int $lesson, ?int $subscription, array $overrides = []): int
    {
        return DB::table('bookings')->insertGetId(array_replace([
            'student_id' => $student->id, 'booked_by_id' => $student->id, 'lesson_id' => $lesson,
            'subscription_id' => $subscription, 'status' => 'completed', 'price_credits' => 1,
            'starts_at' => '2026-12-11 10:00:00', 'ends_at' => '2026-12-11 10:30:00',
        ], $overrides));
    }
}
