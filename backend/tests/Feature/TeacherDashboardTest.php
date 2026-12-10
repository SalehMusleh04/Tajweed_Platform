<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = '/api/teacher';
    private const HEADERS = ['Origin' => 'http://localhost:5173'];

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_teacher_endpoints_enforce_role_and_active_account(): void
    {
        $paths = ['/me', '/dashboard', '/dashboard/financial', '/dashboard/calendar?month=2026-12'];
        foreach ($paths as $path) {
            $this->getJson(self::ROOT.$path)->assertUnauthorized();
        }

        foreach (['student', 'parent', 'admin', 'teacher'] as $role) {
            $this->actingAs(User::factory()->create([
                'role' => $role, 'status' => $role === 'teacher' ? 'suspended' : 'active',
            ]), 'web');
            foreach ($paths as $path) {
                $this->getJson(self::ROOT.$path)->assertForbidden();
            }
        }
    }

    public function test_teacher_session_persists_via_database_cookie_and_logout_invalidates_it(): void
    {
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $credentials = ['email' => $teacher->email, 'password' => 'password'];

        $this->postJson('/api/account/login', $credentials)->assertStatus(419);
        $this->get('/sanctum/csrf-cookie', self::HEADERS)->assertNoContent()->assertCookie('XSRF-TOKEN');
        $login = $this->postJson('/api/account/login', $credentials, self::HEADERS)
            ->assertOk()->assertJsonPath('data.role', 'teacher');
        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->withCredentials();
        $this->app['auth']->forgetGuards();
        $this->getJson(self::ROOT.'/me', self::HEADERS)->assertOk()
            ->assertJsonPath('data.id', $teacher->id)->assertJsonPath('data.approval_status', 'draft');
        $this->getJson('/api/admin/dashboard', self::HEADERS)->assertForbidden();
        $this->postJson('/api/account/logout', [], self::HEADERS)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson(self::ROOT.'/me', self::HEADERS)->assertUnauthorized();
    }

    public function test_two_teachers_see_only_their_statistics_earnings_and_calendar(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 11, 30)->setTime(21, 0));
        [$teacherA, $teacherB] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        [$studentA, $studentB] = User::factory()->count(2)->create(['role' => 'student']);
        DB::table('teacher_profiles')->insert([
            'user_id' => $teacherA->id, 'approval_status' => 'rejected', 'rejection_reason' => 'راجع المؤهلات',
        ]);
        $topic = DB::table('topics')->insertGetId(['name' => 'Fixture topic', 'level' => 'تأسيسي']);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'Plan', 'price_jod' => 10, 'credits' => 5]);
        $statuses = ['reserved', 'confirmed', 'awaiting_approval', 'completed', 'cancelled', 'disputed', 'no_show'];

        foreach ([[$teacherA, $studentA], [$teacherB, $studentB]] as [$teacher, $student]) {
            $lesson = DB::table('lessons')->insertGetId([
                'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => "Lesson {$teacher->id}",
                'description' => 'Fixture', 'price_credits' => 1,
            ]);
            $subscription = DB::table('subscriptions')->insertGetId([
                'owner_id' => $student->id, 'plan_id' => $plan, 'credits_total' => 5,
                'starts_at' => '2026-11-01', 'expires_at' => '2027-01-01',
            ]);
            DB::table('payments')->insert([
                'payer_id' => $student->id, 'plan_id' => $plan, 'subscription_id' => $subscription,
                'amount' => $teacher->is($teacherA) ? 10 : 20, 'status' => 'succeeded',
            ]);
            foreach ($teacher->is($teacherA) ? $statuses : ['completed'] as $index => $status) {
                DB::table('bookings')->insert([
                    'booked_by_id' => $student->id, 'student_id' => $student->id, 'lesson_id' => $lesson,
                    'subscription_id' => $subscription, 'status' => $status, 'price_credits' => 1,
                    'starts_at' => $index === 0 && $teacher->is($teacherA) ? '2026-11-30 20:59:59' : "2026-11-30 21:0{$index}:00",
                    'ends_at' => '2026-11-30 22:00:00',
                ]);
            }
        }

        $this->actingAs($teacherA, 'web');
        $this->getJson(self::ROOT.'/me')->assertOk()->assertJsonPath('data.approval_status', 'rejected');
        $dashboard = $this->getJson(self::ROOT."/dashboard?teacher_id={$teacherB->id}")
            ->assertOk()
            ->assertJsonPath('data.statistics.total_lessons', 1)
            ->assertJsonPath('data.statistics.total_students', 1)
            ->assertJsonPath('data.statistics.upcoming_bookings', 1)
            ->assertJsonPath('data.statistics.total_teacher_earnings', '1.800')
            ->assertJsonPath('data.approval.status', 'rejected')
            ->assertJsonPath('data.approval.rejection_reason', 'راجع المؤهلات');
        foreach ($statuses as $status) {
            $dashboard->assertJsonPath("data.bookings.{$status}_bookings", 1);
        }
        $this->getJson(self::ROOT."/dashboard/financial?months=3&teacher_id={$teacherB->id}")
            ->assertOk()->assertJsonCount(3, 'data.months')
            ->assertJsonPath('data.months.2', ['month' => '2026-12', 'teacher_earnings' => '1.800']);
        $this->getJson(self::ROOT.'/dashboard/calendar?month=2026-11')->assertOk()
            ->assertJsonPath('data.counts.2026-11-30', 1);
        $this->getJson(self::ROOT."/dashboard/calendar?month=2026-12&teacher_id={$teacherB->id}")
            ->assertOk()->assertJsonPath('data.counts.2026-12-01', 6);
        $schedule = $this->getJson(self::ROOT."/dashboard/calendar?date=2026-12-01&student_id={$studentB->id}")
            ->assertOk()->assertJsonCount(6, 'data')->assertJsonPath('meta.total', 6)
            ->assertJsonPath('data.0.starts_at', '2026-11-30T21:01:00.000000Z')
            ->assertJsonPath('data.0.student', $studentA->only(['first_name', 'last_name']));
        foreach ($schedule->json('data') as $booking) {
            $this->assertSame("Lesson {$teacherA->id}", $booking['lesson']);
            $this->assertSame(['id', 'lesson', 'student', 'starts_at', 'ends_at', 'status'], array_keys($booking));
        }
        $this->getJson(self::ROOT.'/dashboard/calendar?date=2026-12-01&page=2')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 6);

        foreach (['POST', 'PATCH', 'PUT', 'DELETE'] as $method) {
            $this->json($method, self::ROOT.'/dashboard/calendar', [
                'teacher_id' => $teacherB->id, 'status' => 'completed', 'role' => 'admin',
            ])->assertStatus(405);
        }
        $this->getJson(self::ROOT.'/dashboard/financial?months=4')->assertUnprocessable();
        foreach (['month=2026-13', 'date=2026-02-30', 'month=2026-12&date=2026-12-01', 'month=2026-12&page=2', 'date=2026-12-01&page=0', ''] as $query) {
            $this->getJson(self::ROOT.'/dashboard/calendar?'.$query)->assertUnprocessable();
        }
        $this->getJson(self::ROOT.'/dashboard/calendar?date=2026-12-02')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($teacherB, 'web');
        $this->getJson(self::ROOT.'/dashboard')->assertOk()
            ->assertJsonPath('data.statistics.total_teacher_earnings', '3.600')
            ->assertJsonPath('data.bookings.total_bookings', 1)
            ->assertJsonPath('data.approval.status', 'draft');
        $this->getJson(self::ROOT.'/dashboard/calendar?date=2026-12-01')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.lesson', "Lesson {$teacherB->id}");

        DB::table('teacher_profiles')->insert(['user_id' => $teacherB->id, 'approval_status' => 'pending']);
        DB::table('bookings')->where('student_id', $studentB->id)->update(['subscription_id' => null]);
        $this->actingAs($teacherB->refresh(), 'web');
        $this->getJson(self::ROOT.'/me')->assertOk()->assertJsonPath('data.approval_status', 'pending');
        $this->getJson(self::ROOT.'/dashboard')->assertOk()
            ->assertJsonPath('data.approval.status', 'pending')
            ->assertJsonPath('data.statistics.earnings_is_complete', false);
        foreach ([3, 6, 12] as $months) {
            $this->getJson(self::ROOT."/dashboard/financial?months={$months}")->assertOk()
                ->assertJsonCount($months, 'data.months')->assertJsonPath('data.is_complete', false);
        }
    }
}
