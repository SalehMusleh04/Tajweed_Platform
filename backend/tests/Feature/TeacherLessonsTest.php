<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherLessonsTest extends TestCase
{
    use RefreshDatabase;

    private const LESSONS = '/api/teacher/lessons';
    private const TOPICS = '/api/teacher/topics';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_lesson_and_topic_reads_require_teacher_role_and_active_account(): void
    {
        $paths = [self::LESSONS, self::LESSONS.'/1', self::TOPICS];
        foreach ($paths as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        foreach (['admin', 'student', 'parent', 'teacher'] as $role) {
            $this->actingAs(User::factory()->create([
                'role' => $role, 'status' => $role === 'teacher' ? 'suspended' : 'active',
            ]), 'web');
            foreach ($paths as $path) {
                $this->getJson($path)->assertForbidden();
            }
        }
    }

    public function test_teachers_read_their_own_lessons_and_available_topics(): void
    {
        [$teacherA, $teacherB] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $available = DB::table('topics')->insertGetId(['name' => 'موضوع متاح', 'level' => 'تأسيسي']);
        $archived = DB::table('topics')->insertGetId(['name' => 'موضوع متوقف', 'level' => 'تكميلي', 'is_active' => false]);
        $lessonA = $this->lesson($teacherA, $archived, 'درس المعلّم الأول');
        $lessonB = $this->lesson($teacherB, $available, 'درس المعلّم الثاني');

        $this->actingAs($teacherA, 'web');
        $this->getJson(self::LESSONS.'?teacher_id='.$teacherB->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $lessonA)->assertJsonPath('data.0.topic.is_active', false);
        $this->getJson(self::LESSONS.'/'.$lessonA)->assertOk()
            ->assertJsonPath('data.description', 'تفاصيل الدرس')
            ->assertJsonPath('data.rejection_reason', 'سبب الرفض');
        $this->getJson(self::LESSONS.'/'.$lessonB.'?teacher_id='.$teacherB->id)->assertNotFound();
        $this->getJson(self::LESSONS.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson(self::LESSONS.'?page=2')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('meta.current_page', 2);
        $this->getJson(self::TOPICS)->assertExactJson(['data' => [
            ['id' => $available, 'name' => 'موضوع متاح', 'level' => 'تأسيسي'],
        ]]);
        $this->getJson('/api/admin/topics')->assertForbidden();
        $this->actingAs($teacherB, 'web')->getJson(self::LESSONS.'/'.$lessonB)->assertOk();
        $this->getJson(self::LESSONS.'/'.$lessonA)->assertNotFound();
    }

    public function test_lesson_writes_scope_ownership_and_validate_privileged_fields_and_bounds(): void
    {
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع معتمد', 'level' => 'تأسيسي']);
        $inactive = DB::table('topics')->insertGetId(['name' => 'موضوع غير متاح', 'level' => 'متقدم', 'is_active' => false]);
        $foreign = self::LESSONS.'/'.$this->lesson($other, $topic, 'درس خاص');
        $curriculum = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'درس جديد']);
        $inactiveCurriculum = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $inactive, 'title' => 'عنوان غير متاح']);
        $disabledTitle = DB::table('curriculum_lessons')->insertGetId([
            'topic_id' => $topic, 'title' => 'عنوان متوقف', 'is_active' => false,
        ]);
        $payload = [
            'topic_id' => $topic, 'curriculum_lesson_id' => $curriculum, 'description' => 'وصف الدرس',
            'duration_minutes' => 30, 'price_credits' => '99999999.99',
        ];

        $this->postJson(self::LESSONS, $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']), 'web')
            ->postJson(self::LESSONS, $payload)->assertForbidden();
        $this->actingAs($teacher, 'web');
        foreach ([
            ['teacher_id' => $other->id, 'status' => 'approved', 'is_active' => false],
            ['price_credits' => '0', 'duration_minutes' => 35],
            ['price_credits' => '0.015', 'duration_minutes' => 0],
            ['price_credits' => '100000000'],
            ['title' => " \t ", 'description' => "\u{00A0}\n"],
        ] as $invalid) {
            $this->postJson(self::LESSONS, array_replace($payload, $invalid))->assertUnprocessable()
                ->assertJsonValidationErrors(array_keys($invalid));
        }

        foreach ([
            'topic_id' => $inactive, 'level' => 'متقدم', 'curriculum_lesson_id' => $inactiveCurriculum,
        ] as $field => $value) {
            $this->postJson(self::LESSONS, array_replace($payload, [$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson(self::LESSONS, array_replace($payload, ['curriculum_lesson_id' => $disabledTitle]))
            ->assertUnprocessable()->assertJsonValidationErrors('curriculum_lesson_id');
        $id = $this->postJson(self::LESSONS, $payload)->assertCreated()
            ->assertJsonPath('data.title', 'درس جديد')
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.price_credits', '99999999.99')
            ->json('data.id');
        $this->assertDatabaseHas('lessons', ['id' => $id, 'teacher_id' => $teacher->id]);
        $this->patchJson($foreign, ['description' => 'غير مصرح'])->assertNotFound();
        $this->patchJson($foreign.'/activation', ['is_active' => false])->assertNotFound();
        $this->postJson($foreign.'/resubmit')->assertNotFound();
        $this->deleteJson($foreign)->assertStatus(405);
        $this->assertDatabaseHas('lessons', ['teacher_id' => $other->id, 'title' => 'درس خاص', 'status' => 'rejected']);
        $this->patchJson(self::LESSONS.'/'.$id, ['rejection_reason' => 'لا يجوز'])->assertUnprocessable();
        $this->patchJson(self::LESSONS.'/'.$id.'/activation', ['is_active' => false])->assertConflict();
        $this->postJson(self::LESSONS.'/'.$id.'/resubmit')->assertConflict();
        $this->postJson(self::TOPICS, ['name' => 'موضوع جديد'])->assertStatus(405);
        $this->postJson(self::LESSONS, $payload)->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
        foreach ([45, 60] as $minutes) {
            $this->postJson(self::LESSONS, array_replace($payload, ['duration_minutes' => $minutes]))->assertCreated();
        }
        $this->actingAs($other, 'web')->postJson(self::LESSONS, $payload)->assertCreated();
        $this->assertTrue(Lesson::withActiveCurriculum()->whereKey($id)->exists());
    }

    public function test_approval_and_booking_history_survive_edits_and_activation_changes(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي', 'is_active' => false]);
        $lesson = $this->lesson($teacher, $topic, 'درس');
        $path = self::LESSONS.'/'.$lesson;
        $booking = [
            'lesson_id' => $lesson, 'booked_by_id' => $student->id, 'student_id' => $student->id,
            'starts_at' => '2026-12-20 12:00:00', 'ends_at' => '2026-12-20 12:30:00',
            'price_credits' => 5, 'status' => 'confirmed',
        ];
        $bookingId = DB::table('bookings')->insertGetId($booking);

        $this->actingAs($teacher, 'web');
        $this->patchJson($path, ['description' => 'وصف منقح'])->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'سبب الرفض');
        $this->patchJson($path.'/activation', ['is_active' => false])->assertConflict();
        $this->postJson($path.'/resubmit')->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.rejection_reason', null);
        $this->postJson($path.'/resubmit')->assertConflict();

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'web')->patchJson('/api/admin/lessons/'.$lesson.'/approve')->assertOk();
        $this->actingAs($teacher, 'web');
        $this->patchJson($path, ['duration_minutes' => 60])->assertUnprocessable()
            ->assertJsonValidationErrors('curriculum_lesson_id');
        $this->patchJson($path, ['price_credits' => '10.50'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.price_credits', '10.50');
        $this->patchJson($path.'/activation', ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('bookings', ['id' => $bookingId, ...$booking]);
        $this->patchJson($path.'/activation', ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $this->assertFalse(Lesson::withActiveCurriculum()->whereKey($lesson)->exists());
    }

    public function test_admin_curriculum_crud_and_active_teacher_catalog(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $other = DB::table('topics')->insertGetId(['name' => 'ثانٍ', 'level' => 'متقدم']);
        $path = "/api/admin/topics/{$topic}/curriculum-lessons";
        $otherPath = "/api/admin/topics/{$other}/curriculum-lessons";
        $catalog = self::TOPICS."/{$topic}/curriculum-lessons";
        $this->actingAs($teacher, 'web')->postJson($path, ['title' => 'عنوان'])->assertForbidden();
        auth()->forgetGuards();
        $this->actingAs($admin, 'web');
        $id = $this->postJson($path, ['title' => 'عنوان'])->assertCreated()->json('data.id');
        $free = $this->postJson($path, ['title' => 'عنوان آخر'])->assertCreated()->json('data.id');
        $this->postJson($path, ['title' => 'عنوان'])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->getJson($path)->assertJsonCount(2, 'data');
        $this->getJson("$otherPath/$id")->assertNotFound();
        $this->patchJson("$path/$free", ['title' => 'بديل', 'topic_id' => $other])->assertOk();
        $this->deleteJson("$otherPath/$free")->assertNoContent();
        $this->actingAs($teacher, 'web')->getJson($catalog)->assertJsonPath('data.0.id', $id);
        $offering = $this->postJson(self::LESSONS, [
            'curriculum_lesson_id' => $id, 'description' => 'وصف', 'duration_minutes' => 30, 'price_credits' => 5,
        ])->assertCreated()->json('data.id');
        auth()->forgetGuards();
        $this->actingAs($admin, 'web');
        $this->getJson("$path/$id")->assertJsonPath('data.lessons_count', 1);
        $this->getJson("/api/admin/lessons/{$offering}")->assertJsonPath('data.curriculum_lesson.title', 'عنوان');
        $this->patchJson("$path/$id", ['title' => 'اسم جديد'])->assertConflict();
        $this->patchJson("$path/$id", ['topic_id' => $other])->assertConflict();
        $this->deleteJson("$path/$id")->assertConflict();
        $this->deleteJson("/api/admin/topics/{$topic}")->assertConflict();
        $this->patchJson("/api/admin/topics/{$topic}", ['level' => 'متقدم'])->assertConflict();
        $this->patchJson("$path/$id", ['is_active' => false])->assertOk();
        $this->actingAs($teacher, 'web');
        $this->getJson($catalog)->assertJsonCount(0, 'data');
        $this->patchJson(self::LESSONS.'/'.$offering, ['description' => 'تعديل'])->assertOk()
            ->assertJsonPath('data.curriculum_lesson_id', $id);
        $this->assertFalse(Lesson::withActiveCurriculum()->whereKey($offering)->exists());
        auth()->forgetGuards();
        $this->actingAs($admin, 'web')->patchJson("$path/$id", ['is_active' => true])->assertOk();
        $this->patchJson("/api/admin/topics/{$topic}", ['is_active' => false])->assertOk();
        $this->assertFalse(Lesson::withActiveCurriculum()->whereKey($offering)->exists());
        $this->actingAs($teacher, 'web')->getJson($catalog)->assertNotFound();
    }

    private function lesson(User $teacher, int $topic, string $title): int
    {
        return DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => $title,
            'description' => 'تفاصيل الدرس', 'price_credits' => 5,
            'status' => 'rejected', 'rejection_reason' => 'سبب الرفض',
        ]);
    }
}
