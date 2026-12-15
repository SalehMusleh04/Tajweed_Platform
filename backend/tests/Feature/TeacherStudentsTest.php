<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherStudentsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_teacher_only_sees_students_and_history_associated_with_their_bookings(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 11)->startOfDay());
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        [$student, $unrelated] = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        $done = $this->booking($teacher, $student, 'completed', '2026-12-09 12:00:00');
        $next = $this->booking($teacher, $student, 'confirmed', '2026-12-12 12:00:00');
        $this->booking($other, $student, 'completed', '2026-12-10 12:00:00');
        $this->booking($other, $unrelated, 'completed', '2026-12-10 12:00:00');

        $path = '/api/teacher/students';
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs($student, 'web')->getJson($path)->assertForbidden();
        $this->actingAs($teacher, 'web');
        $this->getJson($path.'?teacher_id='.$other->id)->assertExactJson([
            'data' => [[
                ...$student->only(['id', 'first_name', 'last_name', 'profile_image']),
                'completed_count' => 1,
                'last_lesson_at' => '2026-12-09T12:00:00.000000Z',
                'upcoming_booking_at' => '2026-12-12T12:00:00.000000Z',
            ]],
            'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
        ]);
        $this->getJson($path.'/'.$student->id.'/bookings')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $next)->assertJsonPath('data.1.id', $done);
        $this->getJson($path.'/'.$unrelated->id.'/bookings')->assertNotFound();
        $this->getJson($path.'?page=0')->assertUnprocessable();
        $this->actingAs($other, 'web')->getJson($path.'/'.$student->id.'/bookings')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_feedback_can_be_edited_by_owning_teacher_and_read_by_eligible_participants(): void
    {
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        [$parent, $unrelated] = User::factory()->count(2)->create(['role' => 'parent', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'parent_id' => $parent->id]);
        $id = $this->booking($teacher, $student, 'completed', '2026-12-09 12:00:00');
        $waiting = $this->booking($teacher, $student, 'confirmed', '2026-12-10 12:00:00');
        $write = "/api/teacher/bookings/{$id}/feedback";
        $read = "/api/account/bookings/{$id}/feedback";

        $this->getJson($read)->assertUnauthorized();
        $this->actingAs($other, 'web')->patchJson($write, ['teacher_feedback' => 'ملاحظة'])->assertNotFound();
        $this->actingAs($teacher, 'web');
        $this->patchJson($write, ['teacher_feedback' => " \t\n"])->assertUnprocessable();
        $this->patchJson("/api/teacher/bookings/{$waiting}/feedback", ['teacher_feedback' => 'ملاحظة'])->assertConflict();
        $this->patchJson($write, ['teacher_feedback' => '  راجع المد  '])->assertOk()
            ->assertJsonPath('data.teacher_feedback', 'راجع المد');
        $this->patchJson($write, ['teacher_feedback' => 'تمرين على المد', 'status' => 'cancelled'])->assertOk();
        $this->assertDatabaseHas('bookings', ['id' => $id, 'teacher_feedback' => 'تمرين على المد', 'status' => 'completed']);
        $this->getJson("/api/teacher/students/{$student->id}/bookings")->assertOk()
            ->assertJsonPath('data.1.teacher_feedback', 'تمرين على المد');
        $this->getJson($read)->assertForbidden();

        $expected = ['data' => ['id' => $id, 'teacher_feedback' => 'تمرين على المد']];
        $this->actingAs($student, 'web')->getJson($read)->assertExactJson($expected);
        $this->patchJson($write, ['teacher_feedback' => 'ملاحظة'])->assertForbidden();
        $this->actingAs($parent, 'web')->getJson($read)->assertForbidden();
        $parent->forceFill(['verification_status' => 'approved'])->save();
        $this->getJson($read)->assertNotFound();
        $student->forceFill(['email' => null, 'password' => null])->save();
        $this->getJson($read)->assertExactJson($expected);
        $unrelated->forceFill(['verification_status' => 'approved'])->save();
        $this->actingAs($unrelated, 'web')->getJson($read)->assertNotFound();
    }

    private function booking(User $teacher, User $student, string $status, string $start): int
    {
        $topic = DB::table('topics')->insertGetId(['name' => "Topic {$teacher->id} {$student->id} {$start}", 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => 'تجويد',
            'description' => 'Test lesson', 'price_credits' => 2,
        ]);
        return DB::table('bookings')->insertGetId([
            'student_id' => $student->id, 'booked_by_id' => $student->id, 'lesson_id' => $lesson,
            'status' => $status, 'starts_at' => $start, 'ends_at' => $start, 'price_credits' => 2,
        ]);
    }
}
