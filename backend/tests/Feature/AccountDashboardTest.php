<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkflowNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_and_lessons_follow_effective_identity_without_financial_data(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'status' => 'active', 'verification_status' => 'approved']);
        $child = User::factory()->create(['role' => 'student', 'status' => 'active', 'parent_id' => $parent->id,
            'email' => null, 'password' => null, 'date_of_birth' => now()->subYears(8), 'child_access_version' => (string) Str::uuid()]);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(16)]);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic,
            'title' => 'درس تجريبي', 'description' => 'تطبيق', 'price_credits' => 4, 'status' => 'approved', 'duration_minutes' => 30]);
        $booking = DB::table('bookings')->insertGetId(['booked_by_id' => $student->id, 'student_id' => $child->id,
            'lesson_id' => $lesson, 'starts_at' => now()->addMinutes(5), 'ends_at' => now()->addMinutes(35),
            'status' => 'confirmed', 'price_credits' => 4, 'meeting_url' => 'https://meeting.example.test/test']);
        app(WorkflowNotifications::class)->send([$child->id], 'payment.succeeded', 'دفعة سرية', 'خاص', 'payment', 1);
        $this->actingAs($parent, 'web')->getJson('/api/account/dashboard')->assertOk()
            ->assertJsonPath('data.managed_children', 1)->assertJsonPath('data.students.0.upcoming.0.id', $booking);
        $bookings = "/api/account/students/{$child->id}/bookings";
        $this->getJson($bookings.'?period=upcoming')->assertOk()->assertJsonPath('data.0.can_manage', false)
            ->assertJsonPath('data.0.price_credits', null)->assertJsonMissingPath('data.0.booked_by_id');
        $this->getJson($bookings.'?period=history')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($bookings.'/'.$booking.'/cancel', ['reason' => 'اختبار'])->assertNotFound();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $headers = ['Origin' => 'http://localhost:5173'];
        $this->withSession(['managed_child' => ['id' => $child->id, 'version' => $child->child_access_version]]);
        $this->getJson('/api/account/dashboard', $headers)->assertOk()->assertJsonPath('data.students.0.student.id', $child->id)
            ->assertJsonMissingPath('data.students.0.active_subscriptions')->assertJsonCount(0, 'data.notifications');
        $this->getJson('/api/account/family-mode/lessons', $headers)->assertOk()
            ->assertJsonPath('data.0.teacher.first_name', $teacher->first_name)->assertJsonPath('data.0.duration_minutes', 30)
            ->assertJsonPath('data.0.meeting_url', 'https://meeting.example.test/test')->assertJsonMissingPath('data.0.price_credits');
        $this->getJson($bookings, $headers)->assertForbidden();
        $this->app['session']->forget('managed_child');
        $this->actingAs($student, 'web')->getJson('/api/account/me')->assertOk()->assertJsonPath('data.can_book', false);
        $this->getJson('/api/account/lessons')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/account/students/{$student->id}/subscriptions")->assertForbidden();
    }
}
