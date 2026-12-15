<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherReviewsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/teacher/reviews';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_only_active_teachers_have_read_only_access(): void
    {
        $this->getJson(self::PATH)->assertUnauthorized();
        foreach (['student', 'parent', 'admin', 'teacher'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => $role === 'teacher' ? 'suspended' : 'active']);
            $this->actingAs($user, 'web')->getJson(self::PATH)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'teacher', 'status' => 'active']), 'web');
        $this->postJson(self::PATH)->assertStatus(405);
        $this->patchJson(self::PATH.'/1', ['rating' => 5])->assertNotFound();
        $this->deleteJson(self::PATH.'/1')->assertNotFound();
        $this->getJson('/api/admin/reviews')->assertForbidden();
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.average', null)->assertJsonPath('summary.distribution.4.count', 0);
    }

    public function test_filters_sort_pagination_and_summary_are_scoped_to_the_teacher(): void
    {
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $lesson = $this->lesson($teacher, $topic, 'تجويد');
        $otherLesson = $this->lesson($other, $topic, 'درس خاص');
        $high = $this->review($teacher, $student, $lesson, 5, '2026-12-01 10:00:00');
        $low = $this->review($teacher, $student, $lesson, 2, '2026-12-02 10:00:00');
        $foreign = $this->review($other, $student, $otherLesson, 1, '2026-12-03 10:00:00');
        $this->review($teacher, $student, $otherLesson, 1, '2026-12-04 10:00:00');

        $this->actingAs($teacher, 'web');
        $expectedReviewer = $student->only(['first_name', 'last_name']);
        $this->getJson(self::PATH.'?teacher_id='.$other->id)->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $low)
            ->assertJsonPath('data.0.reviewer', $expectedReviewer)->assertJsonPath('data.0.lesson', 'تجويد')
            ->assertJsonPath('summary.total', 2)->assertJsonPath('summary.average', 3.5);
        $this->getJson(self::PATH.'?rating=5')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $high)
            ->assertJsonPath('meta.total', 1)->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.distribution', [
                ['rating' => 1, 'count' => 0], ['rating' => 2, 'count' => 1], ['rating' => 3, 'count' => 0],
                ['rating' => 4, 'count' => 0], ['rating' => 5, 'count' => 1],
            ]);
        foreach (['oldest', 'highest'] as $sort) {
            $this->getJson(self::PATH.'?sort='.$sort)->assertOk()->assertJsonPath('data.0.id', $high);
        }
        $this->getJson(self::PATH.'?sort=lowest')->assertOk()->assertJsonPath('data.0.id', $low);
        $this->getJson(self::PATH.'?page=2')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.current_page', 2);
        $this->getJson(self::PATH.'?rating=6&sort=invalid&page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['rating', 'sort', 'page']);
        $this->actingAs($other, 'web')->getJson(self::PATH)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $foreign);
    }

    private function lesson(User $teacher, int $topic, string $title): int
    {
        return DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => $title,
            'description' => 'Test lesson', 'price_credits' => 2,
        ]);
    }

    private function review(User $teacher, User $student, int $lesson, int $rating, string $createdAt): int
    {
        $booking = DB::table('bookings')->insertGetId([
            'student_id' => $student->id, 'booked_by_id' => $student->id, 'lesson_id' => $lesson,
            'status' => 'completed', 'starts_at' => $createdAt, 'ends_at' => $createdAt, 'price_credits' => 2,
        ]);
        return DB::table('reviews')->insertGetId([
            'booking_id' => $booking, 'reviewer_id' => $student->id, 'teacher_id' => $teacher->id,
            'rating' => $rating, 'comment' => 'تعليق تجريبي', 'created_at' => $createdAt,
        ]);
    }
}
