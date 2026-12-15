<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Services\BookingService;
use App\Services\WorkflowNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LearningProgressTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = [
        'understanding_level' => 'excellent', 'mastery_status' => 'mastered',
        'teacher_notes' => '<b>نص خاص</b>', 'recommendations' => 'راجع الدرس.',
    ];

    public function test_teacher_assesses_attended_booking_and_finalize_notifies_once(): void
    {
        [$parent, $child] = $this->family();
        $teacher = $this->teacher();
        [$lesson, $curriculum] = $this->offering($teacher);
        $booking = $this->booking($child, $lesson, 'awaiting_approval');
        $url = "/api/teacher/bookings/{$booking->id}/progress";
        $this->actingAs($this->teacher(), 'web')->putJson($url, self::REPORT)->assertNotFound();
        $this->actingAs($teacher, 'web')->putJson($url, [...self::REPORT, 'mastery_status' => 'invalid'])->assertUnprocessable();
        $this->putJson($url, [...self::REPORT, 'understanding_level' => 'invalid'])->assertUnprocessable();
        $reportId = $this->putJson($url, [...self::REPORT, 'student_id' => $parent->id])->assertCreated()->json('data.id');
        $this->putJson($url, self::REPORT)->assertOk()->assertJsonPath('data.id', $reportId);
        $this->assertDatabaseCount('lesson_progress', 1);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'teacher_feedback' => 'ملاحظة سابقة']);
        $this->assertSame(0, $child->notifications()->where('type', 'like', 'progress.%')->count());
        $overview = "/api/account/students/{$child->id}/progress";
        $this->actingAs($parent, 'web')->getJson($overview)->assertOk()->assertJsonPath('data.assessed_sessions', 0);
        $this->getJson($overview.'/reports/'.$reportId)->assertNotFound();
        app(BookingService::class)->complete($booking);
        $this->getJson($overview)->assertOk()->assertJsonPath('data.learning_minutes', 30)->assertJsonPath('data.mastery.percentage', 100);
        $this->getJson($overview.'/reports/'.$reportId)->assertOk()->assertJsonPath('data.teacher_notes', self::REPORT['teacher_notes']);
        foreach ([$child, $parent] as $recipient) {
            $notices = $recipient->notifications()->where('type', 'like', 'progress.%')->get();
            $this->assertCount(3, $notices);
            $this->assertStringNotContainsString('نص خاص', $notices->toJson(JSON_UNESCAPED_UNICODE));
        }

        $this->actingAs($teacher, 'web')->putJson($url, [...self::REPORT, 'teacher_notes' => 'تحديث'])->assertOk();
        $this->putJson($url, [...self::REPORT, 'teacher_notes' => 'تحديث ثانٍ'])->assertOk();
        $this->assertSame(1, $parent->notifications()->where('type', 'progress.updated')->count());
        $this->assertSame(1, $child->notifications()->where('type', 'progress.mastered')->count());
        $this->assertDatabaseHas('curriculum_lessons', ['id' => $curriculum]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'web')->getJson('/api/admin/progress-reports?'.http_build_query([
            'student_id' => $child->id, 'teacher_id' => $teacher->id, 'level' => 'تأسيسي', 'mastery_status' => 'mastered',
        ]))->assertOk()->assertJsonPath('data.0.id', $reportId);
        $this->getJson('/api/admin/progress-reports/'.$reportId)->assertOk()->assertJsonPath('data.teacher_id', $teacher->id);
        $this->putJson('/api/admin/progress-reports/'.$reportId, self::REPORT)->assertMethodNotAllowed();
    }

    public function test_educational_calculations_use_latest_eligible_report_and_current_denominator(): void
    {
        $student = $this->student();
        $teacher = $this->teacher();
        [$lesson, $curriculum, $topic] = $this->offering($teacher);
        $inactive = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'درس متوقف', 'is_active' => false]);
        $disabled = $this->lesson($teacher, $topic, $inactive);
        $legacy = $this->lesson($teacher, $topic, null);
        $this->booking($student, $lesson, 'completed', 9);
        foreach ([[$lesson, 'completed', 7, 'mastered'], [$lesson, 'completed', 6, 'in_progress'],
            [$lesson, 'disputed', 5, 'mastered'], [$disabled, 'completed', 4, 'mastered'], [$legacy, 'completed', 3, 'mastered']] as [$offering, $status, $days, $mastery]) {
            $this->booking($student, $offering, $status, $days)->lessonProgress()->create([
                ...self::REPORT, 'mastery_status' => $mastery, 'understanding_level' => $mastery === 'mastered' ? 'excellent' : 'needs_practice',
            ]);
        }
        $this->actingAs($student, 'web')->getJson('/api/account/progress')
            ->assertOk()->assertJsonPath('data.completed_lessons', 5)->assertJsonPath('data.learning_minutes', 150)
            ->assertJsonPath('data.assessed_sessions', 4)->assertJsonPath('data.mastery.total', 1)
            ->assertJsonPath('data.mastery.mastered', 0)->assertJsonPath('data.levels.1.percentage', 0)
            ->assertJsonPath('data.practice.0.id', $curriculum)->assertJsonPath('data.lessons.1.active', false)
            ->assertJsonPath('data.lessons.1.mastery_status', 'mastered');
        $this->getJson('/api/account/progress/history')->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.0.is_trial', true);
        $this->getJson('/api/account/progress/recommendations')->assertOk()->assertJsonCount(4, 'data');
        $this->actingAs($this->student(), 'web')->getJson('/api/account/progress/reports/1')->assertNotFound();
        $this->actingAs($teacher, 'web');
        foreach (['reserved', 'cancelled', 'no_show', 'confirmed', 'disputed'] as $state) {
            $booking = $this->booking($student, $lesson, $state);
            $this->putJson("/api/teacher/bookings/{$booking->id}/progress", self::REPORT)->assertConflict();
        }
        $future = $this->booking($student, $lesson, 'completed', -2);
        $this->putJson("/api/teacher/bookings/{$future->id}/progress", self::REPORT)->assertConflict();
        $future->forceFill(['ends_at' => now()->subHour(), 'teacher_confirmed_at' => null])->saveQuietly();
        $this->putJson("/api/teacher/bookings/{$future->id}/progress", self::REPORT)->assertConflict();
    }

    public function test_child_mode_hides_finances_and_safety_reports_are_confidential(): void
    {
        [$parent, $child] = $this->family();
        [, $foreign] = $this->family();
        $support = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        config(['safeguarding.support_user_ids' => [$support->id], 'sanctum.stateful' => ['localhost:5173']]);
        $this->actingAs($parent, 'web')->getJson("/api/account/students/{$foreign->id}/progress")->assertNotFound();
        $this->postJson('/api/account/safety-reports', ['category' => 'safety', 'description' => 'اختبار'])->assertForbidden();
        $notices = app(WorkflowNotifications::class);
        $notices->send([$child->id], 'progress.created', 'تقرير', 'رسالة', 'progress', 1, 'test');
        $notices->send([$child->id], 'payment.succeeded', 'دفعة', 'رسالة', 'payment', 1, 'test');
        $payment = $child->notifications()->where('type', 'payment.succeeded')->firstOrFail();
        $education = $child->notifications()->where('type', 'progress.created')->firstOrFail();
        $headers = ['Origin' => 'http://localhost:5173'];
        $this->withSession(['managed_child' => ['id' => $child->id, 'version' => $child->child_access_version]]);
        $this->getJson('/api/account/progress', $headers)->assertOk()->assertJsonMissingPath('data.credits');
        $this->getJson("/api/account/students/{$child->id}/progress", $headers)->assertForbidden();
        $url = '/api/account/family-mode/notifications';
        $this->getJson($url.'/feed', $headers)->assertOk()
            ->assertJsonPath('data.0.id', $education->id)->assertJsonMissingPath('data.0.data.entity_id');
        $this->getJson($url.'/unread-count', $headers)->assertOk()->assertJsonPath('data.unread_count', 1);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('meta.unread_count', 1)->assertJsonCount(1, 'data');
        $this->getJson($url.'/'.$payment->id, $headers)->assertNotFound();
        $this->patchJson($url.'/'.$payment->id.'/read', [], $headers)->assertNotFound();
        $this->patchJson($url.'/'.$education->id.'/read', [], $headers)->assertNoContent();
        $this->patchJson($url.'/read-all', [], $headers)->assertNoContent();
        $this->assertNull($payment->fresh()->read_at);
        $reference = $this->postJson('/api/account/safety-reports', ['category' => 'safety', 'description' => 'بلاغ خاص'], $headers)
            ->assertCreated()->json('data.reference');
        $this->assertDatabaseHas('safety_reports', ['id' => $reference, 'student_id' => $child->id]);
        $this->assertSame(0, $parent->notifications()->count());
        $this->app['session']->forget('managed_child');
        $this->actingAs($admin, 'web')->getJson('/api/admin/safety-reports/'.$reference)->assertForbidden();
        auth()->forgetGuards();
        $this->actingAs($parent, 'web')->getJson('/api/admin/safety-reports/'.$reference)->assertForbidden();
        auth()->forgetGuards();
        $this->actingAs($support, 'web')->getJson('/api/admin/safety-reports/'.$reference)->assertOk()->assertJsonPath('data.description', 'بلاغ خاص');
        auth()->forgetGuards();
        $child->forceFill(['child_independent_at' => now(), 'date_of_birth' => now()->subYears(14)])->saveQuietly();
        $this->actingAs($parent, 'web')->getJson("/api/account/students/{$child->id}/progress")->assertNotFound();
        $teacher = $this->teacher();
        [$lesson] = $this->offering($teacher);
        $booking = $this->booking($child, $lesson, 'completed');
        $this->actingAs($teacher, 'web')->putJson("/api/teacher/bookings/{$booking->id}/progress", self::REPORT)->assertCreated();
        $this->assertSame(0, $parent->notifications()->where('type', 'like', 'progress.%')->count());
        $this->actingAs($child, 'web')->getJson('/api/account/progress')->assertOk()->assertJsonPath('data.assessed_sessions', 1);
    }

    public function test_missing_assessment_reminder_is_deduplicated_and_direct_student_can_report(): void
    {
        $student = $this->student();
        $teacher = $this->teacher();
        [$lesson] = $this->offering($teacher);
        $booking = $this->booking($student, $lesson, 'awaiting_approval');
        $booking->forceFill(['teacher_confirmed_at' => now()->subHours(3)])->saveQuietly();
        $this->artisan('notifications:remind')->assertSuccessful();
        $this->artisan('notifications:remind')->assertSuccessful();
        $this->assertSame(1, $teacher->notifications()->where('type', 'progress.reminder')->count());
        $this->assertSame(0, $student->notifications()->where('type', 'progress.reminder')->count());
        $this->actingAs($student, 'web')->postJson('/api/account/safety-reports', [
            'category' => 'conduct', 'description' => 'بلاغ طالب مستقل', 'booking_id' => $booking->id,
        ])->assertCreated();
        $this->assertDatabaseHas('safety_reports', ['student_id' => $student->id, 'booking_id' => $booking->id]);
        $this->actingAs($teacher, 'web')->getJson('/api/admin/safety-reports')->assertForbidden();
    }

    public function test_student_progress_uses_canonical_mastery_and_paginates_private_activity(): void
    {
        $root = '/api/account/progress';
        $this->getJson($root)->assertUnauthorized();
        $teacher = $this->teacher();
        $this->actingAs($teacher, 'web')->getJson($root)->assertForbidden();
        $student = $this->student();
        $this->actingAs($student, 'web')->getJson($root)->assertOk()->assertJsonPath('data.mastery.assessed', 0)
            ->assertJsonPath('data.mastery.total', 0);

        [$offer, $canonical, $topic] = $this->offering($teacher);
        $secondTeacher = $this->teacher();
        $secondOffer = $this->lesson($secondTeacher, $topic, $canonical);
        DB::table('curriculum_lessons')->insert(['topic_id' => $topic, 'title' => 'بلا تقييم']);
        $this->booking($student, $offer, 'completed', 3)->lessonProgress()->create(self::REPORT);
        $last = $this->booking($student, $secondOffer, 'completed', 2);
        $last->lessonProgress()->create(array_replace(self::REPORT, ['mastery_status' => 'mastered', 'recommendations' => 'اقرأ الأمثلة']));
        $this->booking($student, $offer, 'cancelled', 1);
        $this->booking($student, $offer, 'no_show', 1);
        $foreign = $this->booking($this->student(), $offer, 'completed', 1);
        $report = $foreign->lessonProgress()->create(self::REPORT);
        for ($i = 0; $i < 15; $i++) $this->booking($student, $offer, 'completed', 5 + $i);

        $this->getJson($root)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.completed_lessons', 17)->assertJsonPath('data.learning_minutes', 510)
            ->assertJsonPath('data.mastery.assessed', 1)->assertJsonPath('data.mastery.mastered', 1)
            ->assertJsonPath('data.mastery.total', 2)->assertJsonPath('data.mastery.percentage', 50)
            ->assertJsonPath('data.levels.0.percentage', 50)->assertJsonPath('data.topics.0.percentage', 50);
        $this->getJson($root.'/history?feedback=1')->assertOk()->assertJsonCount(15, 'data')
            ->assertJsonPath('data.0.id', $last->id)->assertJsonPath('data.0.teacher.first_name', $secondTeacher->first_name)
            ->assertJsonPath('data.0.teacher_feedback', 'ملاحظة سابقة')->assertJsonMissingPath('data.0.teacher.email');
        $this->getJson($root.'/history?page=2')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($root.'/recommendations')->assertOk()->assertJsonPath('data.0.curriculum_lesson_id', $canonical);
        $this->getJson($root.'/reports/'.$report->id)->assertNotFound();
        $this->getJson('/api/student/my-learning/progress')->assertOk()->assertJsonPath('data.curriculum_progress.percentage', 50);
    }

    private function student(array $fields = []): User
    {
        return User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(22), ...$fields]);
    }

    private function family(): array
    {
        $parent = User::factory()->create(['role' => 'parent', 'status' => 'active', 'verification_status' => 'approved']);
        $child = $this->student(['parent_id' => $parent->id, 'email' => null, 'password' => null,
            'date_of_birth' => now()->subYears(8), 'child_access_version' => (string) Str::uuid()]);
        return [$parent, $child];
    }

    private function teacher(): User
    {
        return User::factory()->create(['role' => 'teacher', 'status' => 'active']);
    }

    private function offering(User $teacher): array
    {
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $curriculum = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'درس']);
        return [$this->lesson($teacher, $topic, $curriculum), $curriculum, $topic];
    }

    private function lesson(User $teacher, int $topic, ?int $curriculum): int
    {
        return DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic,
            'curriculum_lesson_id' => $curriculum, 'title' => 'درس', 'description' => 'تطبيق',
            'price_credits' => 4, 'status' => 'approved', 'duration_minutes' => 30]);
    }

    private function booking(User $student, int $lesson, string $status, int $days = 2): Booking
    {
        $end = now()->subDays($days)->startOfMinute();
        $id = DB::table('bookings')->insertGetId([
            'student_id' => $student->id, 'booked_by_id' => $student->id, 'lesson_id' => $lesson,
            'starts_at' => $end->copy()->subMinutes(30), 'ends_at' => $end, 'status' => $status,
            'teacher_confirmed_at' => $end, 'completed_at' => $status === 'completed' ? $end : null,
            'price_credits' => 0, 'is_trial' => true, 'teacher_feedback' => 'ملاحظة سابقة',
        ]);
        return Booking::findOrFail($id);
    }
}
