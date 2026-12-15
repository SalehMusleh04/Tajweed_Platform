<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EarningsService;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    public function test_safe_demo_refresh_and_dashboard_endpoints(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if ($connection->getDriverName() !== 'mysql' || ! preg_match('/^tajweed_demo_test_[a-f0-9]{12}$/D', $database)) {
            $this->markTestSkipped('Requires a disposable MariaDB demo test database.');
        }
        $this->assertSame([], Schema::getTables($database));
        config(['demo_data.password' => bin2hex(random_bytes(16)), 'demo_data.parent_pin' => (string) random_int(100000, 999999)]);
        $migrations = array_filter(glob(database_path('migrations/*.php')), fn ($file) => ! str_contains($file, 'create_levels_table'));
        $this->assertSame(0, Artisan::call('migrate', ['--path' => array_values($migrations), '--realpath' => true]));
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->seed([SubscriptionPlanSeeder::class, CurriculumSeeder::class]);
        $preserved = $this->snapshot();

        $this->seed(DemoDataSeeder::class);
        $this->assertDataset($preserved);
        $firstTeacher = User::where('email', 'demo.teacher.01@example.test')->firstOrFail();
        $this->seed(DemoDataSeeder::class);
        $this->assertDataset($preserved);
        $teacher = User::where('email', 'demo.teacher.01@example.test')->firstOrFail();
        $this->assertNotSame($firstTeacher->id, $teacher->id);

        $this->actingAs($admin, 'web');
        foreach (['dashboard', 'dashboard/financial', 'teachers', 'students', 'topics', 'lessons', 'bookings',
            'reviews', 'subscriptions', 'payments', 'subscription-plans', 'earnings'] as $route) {
            $this->getJson('/api/admin/'.$route)->assertOk();
        }
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonStructure(['data' => ['unread_count']]);
        auth()->forgetGuards();
        $this->actingAs($teacher, 'web');
        foreach (['dashboard', 'dashboard/financial', 'lessons', 'availability', 'bookings', 'students',
            'reviews', 'earnings', 'earnings/bookings', 'profile'] as $route) {
            $this->getJson('/api/teacher/'.$route)->assertOk();
        }
        $this->getJson('/api/notifications')->assertOk()->assertJsonStructure(['data' => [['data' => ['title', 'entity_id']]]]);

        User::factory()->create(['role' => 'student', 'email' => 'unknown-owner@example.test']);
        try {
            $this->seed(DemoDataSeeder::class);
            $this->fail('Refresh should refuse the unclassified account.');
        } catch (RuntimeException $failure) {
            $this->assertStringContainsString('lacks the demo dataset identity', $failure->getMessage());
        }
        $this->assertDatabaseHas('users', ['id' => $teacher->id]);
        $this->assertSame(600, DB::table('bookings')->count());
    }

    private function snapshot(): string
    {
        return json_encode([
            DB::table('users')->where('role', 'admin')->orderBy('id')->get(),
            DB::table('topics')->orderBy('id')->get(), DB::table('curriculum_lessons')->orderBy('id')->get(),
            DB::table('subscription_plans')->orderBy('id')->get(),
        ], JSON_THROW_ON_ERROR);
    }

    private function assertDataset(string $preserved): void
    {
        $this->assertSame($preserved, $this->snapshot());
        foreach (['teacher' => 20, 'student' => 80, 'parent' => 15] as $role => $count) {
            $this->assertSame($count, DB::table('users')->where('role', $role)->count());
        }
        foreach (['lessons' => 180, 'bookings' => 600, 'reviews' => 150, 'subscriptions' => 100,
            'payments' => 110, 'teacher_availabilities' => 80, 'lesson_progress' => 250, 'safety_reports' => 5] as $table => $count) {
            $this->assertSame($count, DB::table($table)->count());
        }
        foreach (['users' => 3, 'teacher_profiles' => 4, 'lessons' => 3,
            'bookings' => 7, 'subscriptions' => 3, 'payments' => 5] as $table => $count) {
            $column = $table === 'teacher_profiles' ? 'approval_status' : 'status';
            $this->assertSame($count, DB::table($table)->distinct()->count($column));
        }
        $this->assertFalse(DB::table('lessons')->whereNull('curriculum_lesson_id')->exists());
        $this->assertFalse(DB::table('lessons')->whereNotIn('duration_minutes', [30, 45, 60])->exists());
        $this->assertFalse(DB::table('reviews as r')->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->where('b.status', '!=', 'completed')->exists());
        $this->assertFalse(DB::table('bookings as b')->join('subscriptions as s', 's.id', '=', 'b.subscription_id')
            ->where(fn ($q) => $q->whereColumn('b.student_id', '!=', 's.owner_id')
                ->orWhereColumn('b.starts_at', '<', 's.starts_at')->orWhereColumn('b.ends_at', '>', 's.expires_at'))->exists());
        $this->assertFalse(DB::table('bookings as a')->join('bookings as b', fn ($join) => $join->on('a.id', '<', 'b.id')
            ->on('a.starts_at', '<', 'b.ends_at')->on('a.ends_at', '>', 'b.starts_at'))
            ->join('lessons as x', 'x.id', '=', 'a.lesson_id')->join('lessons as y', 'y.id', '=', 'b.lesson_id')
            ->where(fn ($q) => $q->whereColumn('x.teacher_id', 'y.teacher_id')->orWhereColumn('a.student_id', 'b.student_id'))->exists());
        $this->assertFalse(DB::table('subscriptions as s')->whereRaw('credits_used + credits_reserved > credits_total')
            ->orWhereRaw("credits_reserved <> (SELECT COALESCE(SUM(price_credits), 0) FROM bookings WHERE subscription_id=s.id AND status IN ('reserved','confirmed','awaiting_approval','disputed'))")
            ->orWhereRaw("credits_used <> (SELECT COALESCE(SUM(CASE WHEN status='cancelled' THEN cancellation_penalty_credits ELSE price_credits END), 0) FROM bookings WHERE subscription_id=s.id AND (status IN ('completed','cancelled') OR (status='no_show' AND no_show_party='student')))")
            ->exists());
        $this->assertSame(30, DB::table('users')->where('role', 'student')->whereNull('email')->whereNull('password')->count());
        $this->assertSame(50, DB::table('users')->where('role', 'student')->whereNotNull('email')->count());
        $this->assertSame(2, DB::table('users')->whereNotNull('child_independent_at')->count());
        $this->assertGreaterThanOrEqual(390, DB::table('notifications')->count());
        $this->assertFalse(DB::table('payments as p')->join('users as u', 'u.id', '=', 'p.checkout_child_id')
            ->where('u.role', '!=', 'student')->orWhereRaw("u.email IS NOT NULL AND u.date_of_birth > DATE_SUB(CURDATE(), INTERVAL 18 YEAR)")
            ->orWhereRaw("p.payer_id <> IF(u.email IS NULL, u.parent_id, u.id)")
            ->orWhere('p.payment_provider', '<>', 'demo')->exists());
        $this->assertFalse(DB::table('users')->whereNull('email')->groupBy('parent_id')->havingRaw('COUNT(*) > 4')->exists());
        $this->assertFalse(DB::table('bookings')->where('is_trial', true)->groupBy('student_id')->havingRaw('COUNT(*) > 1')->exists());
        $this->assertFalse(DB::table('lesson_progress as p')->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->where('b.status', '<>', 'completed')->orWhereNull('b.teacher_confirmed_at')->exists());
        $this->assertTrue(DB::table('lesson_progress as p')->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->join('lessons as l', 'l.id', '=', 'b.lesson_id')->groupBy('b.student_id', 'l.curriculum_lesson_id')
            ->havingRaw('COUNT(*) > 1')->exists());
        $earnings = app(EarningsService::class)->calculate();
        $this->assertSame(['0.90', '0.10'], [$earnings['teacher_rate'], $earnings['platform_rate']]);
        $this->assertTrue($earnings['is_complete']);
        $this->assertCount(16, $earnings['teachers']);
        foreach ($earnings['teachers'] as $teacher) {
            $this->assertGreaterThan(0, (float) $teacher['teacher_earnings']);
        }
    }
}
