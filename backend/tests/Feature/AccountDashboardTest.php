<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkflowNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_and_lessons_follow_signed_in_student_without_financial_data(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'status' => 'active', 'verification_status' => 'approved']);
        $child = User::factory()->create(['role' => 'student', 'status' => 'active', 'parent_id' => $parent->id,
            'date_of_birth' => now()->subYears(16)]);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(16)]);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic,
            'title' => 'درس تجريبي', 'description' => 'تطبيق', 'price_credits' => 4, 'status' => 'approved', 'duration_minutes' => 30]);
        $booking = DB::table('bookings')->insertGetId(['booked_by_id' => $student->id, 'student_id' => $child->id,
            'lesson_id' => $lesson, 'starts_at' => now()->addMinutes(5), 'ends_at' => now()->addMinutes(35),
            'status' => 'confirmed', 'price_credits' => 4, 'meeting_url' => 'https://meeting.example.test/test']);
        app(WorkflowNotifications::class)->send([$child->id], 'payment.succeeded', 'دفعة سرية', 'خاص', 'payment', 1);
        $this->actingAs($parent, 'web')->getJson('/api/account/dashboard')->assertForbidden();
        $this->actingAs($student, 'web')->getJson('/api/account/dashboard')->assertOk()
            ->assertJsonPath('data.students.0.student.id', $student->id)->assertJsonCount(0, 'data.students.0.upcoming');
        $this->getJson('/api/student/bookings/'.$booking)->assertNotFound();
        $this->actingAs($child, 'web')->getJson('/api/account/me')->assertOk()->assertJsonPath('data.can_book', false);
        $this->getJson('/api/account/dashboard')->assertOk()->assertJsonPath('data.students.0.upcoming.0.id', $booking)
            ->assertJsonMissingPath('data.students.0.active_subscriptions')->assertJsonCount(0, 'data.notifications');
        $this->getJson('/api/student/bookings/'.$booking)->assertOk()->assertJsonMissingPath('data.credits')
            ->assertJsonPath('data.actions.cancel', false);
        $this->getJson('/api/student/subscriptions')->assertForbidden();
    }

    public function test_dashboard_reports_available_credits_from_the_active_subscription(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1995-01-01']);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'خطة لوحة الطالب', 'price_jod' => 10, 'credits' => 20]);
        DB::table('subscriptions')->insert(['owner_id' => $student->id, 'plan_id' => $plan,
            'credits_total' => 20, 'credits_reserved' => 2.25, 'credits_used' => 4.50,
            'starts_at' => now()->subDay(), 'expires_at' => now()->addMonth(), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($student, 'web')->getJson('/api/account/dashboard')->assertOk()
            ->assertJsonPath('data.students.0.active_subscriptions', 1)
            ->assertJsonPath('data.students.0.credits_available', '13.25');
    }
}
