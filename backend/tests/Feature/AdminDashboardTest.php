<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_dashboard_lists_put_new_additions_first_before_pagination(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']), 'web');
        $topic = [
            'name' => 'الموضوع الأول', 'level' => 'تأسيسي', 'created_at' => now()->subDay(),
        ];
        $oldTopic = DB::table('topics')->insertGetId($topic);
        $newTopic = DB::table('topics')->insertGetId([
            ...$topic, 'name' => 'الموضوع الجديد', 'created_at' => now()->subDays(2),
        ]);
        $this->getJson('/api/admin/topics')->assertOk()
            ->assertJsonPath('data.0.id', $newTopic)->assertJsonPath('data.1.id', $oldTopic);

        $oldStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $newStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $this->getJson('/api/admin/students?page=1&per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $newStudent->id);
        $this->getJson('/api/admin/students?page=2&per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $oldStudent->id);
    }

    public function test_overview_endpoints_require_an_active_admin(): void
    {
        $paths = [
            '/api/admin/dashboard',
            '/api/admin/dashboard/financial',
            '/api/admin/bookings',
            '/api/admin/bookings/calendar?month=2026-12',
        ];

        foreach ($paths as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']));
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'suspended']));
        $this->getJson($paths[0])->assertForbidden();
    }

    public function test_admin_session_login_identity_and_logout(): void
    {
        $headers = ['Origin' => 'http://localhost:5173'];
        config(['sanctum.stateful' => ['localhost:5173']]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'profile_image' => 'https://example.test/admin.png',
        ]);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);

        $this->get('/sanctum/csrf-cookie', $headers)->assertNoContent()->assertCookie('XSRF-TOKEN');
        $this->postJson('/api/admin/login', ['email' => $admin->email, 'password' => 'incorrect'], $headers)
            ->assertUnauthorized();
        $this->postJson('/api/admin/login', ['email' => $student->email, 'password' => 'password'], $headers)
            ->assertForbidden();
        $this->postJson('/api/admin/login', ['email' => $admin->email, 'password' => 'password'], $headers)
            ->assertOk()->assertJsonPath('user.id', $admin->id);
        $this->getJson('/api/admin/me', $headers)->assertOk()
            ->assertJsonPath('email', $admin->email)
            ->assertJsonPath('profile_image', $admin->profile_image);
        $this->postJson('/api/admin/logout', [], $headers)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/admin/me', $headers)->assertUnauthorized();
    }

    public function test_dashboard_totals_financial_periods_and_amman_calendar(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->startOfDay());
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        DB::table('teacher_profiles')->insert(['user_id' => $teacher->id, 'approval_status' => 'pending']);
        $topicId = DB::table('topics')->insertGetId(['name' => 'Fixture topic', 'level' => 'تأسيسي']);
        $lessonId = DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topicId, 'title' => 'Fixture lesson',
            'description' => 'Fixture', 'price_credits' => 1,
        ]);
        $planId = DB::table('subscription_plans')->insertGetId([
            'name' => 'Fixture plan', 'price_jod' => 10, 'credits' => 5,
        ]);
        $subscriptionId = DB::table('subscriptions')->insertGetId([
            'owner_id' => $student->id, 'plan_id' => $planId, 'credits_total' => 5,
            'starts_at' => '2026-11-01', 'expires_at' => '2027-01-01',
        ]);
        DB::table('payments')->insert([
            ['payer_id' => $student->id, 'plan_id' => $planId, 'subscription_id' => $subscriptionId,
                'amount' => 10, 'status' => 'succeeded'],
            ['payer_id' => $student->id, 'plan_id' => $planId, 'subscription_id' => null,
                'amount' => 5, 'status' => 'refunded'],
        ]);

        $statuses = ['reserved', 'confirmed', 'awaiting_approval', 'completed', 'cancelled', 'disputed', 'no_show'];
        foreach ($statuses as $index => $status) {
            DB::table('bookings')->insert([
                'booked_by_id' => $student->id, 'student_id' => $student->id,
                'lesson_id' => $lessonId, 'subscription_id' => $subscriptionId,
                'status' => $status, 'price_credits' => 1,
                'cancellation_penalty_credits' => $status === 'cancelled' ? 0.5 : 0,
                'no_show_party' => $status === 'no_show' ? 'student' : null,
                'starts_at' => $index === 0 ? '2026-11-30 20:59:59' : "2026-11-30 21:0{$index}:00",
                'ends_at' => '2026-11-30 22:00:00',
            ]);
        }

        $this->actingAs($admin);
        $dashboard = $this->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('data.users.total_teachers', 1)
            ->assertJsonPath('data.users.total_students', 1)
            ->assertJsonPath('data.users.active_students', 1)
            ->assertJsonPath('data.requires_attention.pending_teachers', 1)
            ->assertJsonPath('data.subscriptions.active_subscriptions', 1)
            ->assertJsonPath('data.bookings.total_bookings', 7)
            ->assertJsonPath('data.financial.total_payments', '10.000')
            ->assertJsonPath('data.financial.total_refunds', '5.000')
            ->assertJsonPath('data.financial.total_lesson_revenue', '5.000')
            ->assertJsonPath('data.financial.total_teacher_earnings', '4.500')
            ->assertJsonPath('data.financial.total_platform_earnings', '0.500')
            ->assertJsonPath('data.financial.earnings_is_complete', true);

        foreach ($statuses as $status) {
            $dashboard->assertJsonPath("data.bookings.{$status}_bookings", 1);
        }

        foreach ([3, 6, 12] as $months) {
            $last = $months - 1;
            $this->getJson("/api/admin/dashboard/financial?months={$months}")->assertOk()
                ->assertJsonCount($months, 'data.months')
                ->assertJsonPath("data.months.{$last}.month", '2026-12')
                ->assertJsonPath("data.months.{$last}.teacher_earnings", '4.500')
                ->assertJsonPath('data.months.0.revenue', '0.000')
                ->assertJsonPath('data.total_revenue', '5.000');
        }

        $this->getJson('/api/admin/bookings/calendar?month=2026-11')->assertExactJson([
            'data' => ['month' => '2026-11', 'counts' => ['2026-11-30' => 1]],
        ]);
        $this->getJson('/api/admin/bookings/calendar?month=2026-12')->assertExactJson([
            'data' => ['month' => '2026-12', 'counts' => ['2026-12-01' => 6]],
        ]);
        $this->getJson('/api/admin/bookings?date=2026-12-01')->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.lesson.title', 'Fixture lesson')
            ->assertJsonPath('data.0.lesson.teacher.id', $teacher->id)
            ->assertJsonPath('data.0.student.id', $student->id);
        $this->getJson('/api/admin/bookings?date=2026-12-02')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('/api/admin/bookings/calendar?month=2026-13')->assertUnprocessable();
        $this->getJson('/api/admin/bookings?date=2026-12-32')->assertUnprocessable();
        $this->getJson('/api/admin/dashboard/financial?months=4')->assertUnprocessable();

        DB::table('bookings')->where('status', 'completed')->update(['subscription_id' => null]);
        $this->getJson('/api/admin/dashboard/financial?months=3')->assertOk()
            ->assertJsonPath('data.is_complete', false)
            ->assertJsonCount(1, 'data.unpriced_booking_ids')
            ->assertJsonPath('data.total_revenue', '3.000');
        $this->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('data.financial.earnings_is_complete', false);
    }
}
