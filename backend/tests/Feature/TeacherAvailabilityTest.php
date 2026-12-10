<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/teacher/availability';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_index_requires_an_active_teacher_and_only_returns_owned_weekly_periods(): void
    {
        $this->getJson(self::PATH)->assertUnauthorized();
        foreach (['student', 'parent', 'admin', 'teacher'] as $role) {
            $this->actingAs(User::factory()->create([
                'role' => $role, 'status' => $role === 'teacher' ? 'suspended' : 'active',
            ]), 'web')->getJson(self::PATH)->assertForbidden();
        }

        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'timezone' => 'Asia/Riyadh']);
        $other = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'timezone' => 'Asia/Amman']);
        $own = $this->period($teacher);
        $foreign = $this->period($other);
        $this->period($teacher, ['specific_date' => '2026-12-18']);

        $this->actingAs($teacher, 'web')->getJson(self::PATH.'?teacher_id='.$other->id)->assertExactJson([
            'data' => [['id' => $own, 'day_of_week' => 1, 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'is_available' => true]],
            'meta' => ['timezone' => 'Asia/Riyadh'],
        ]);
        $this->actingAs($other, 'web')->getJson(self::PATH)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $foreign);
    }

    private function period(User $teacher, array $overrides = []): int
    {
        return DB::table('teacher_availabilities')->insertGetId(array_replace([
            'teacher_id' => $teacher->id,
            'day_of_week' => 1,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'is_available' => true,
        ], $overrides));
    }

    public function test_writes_validate_input_and_prevent_active_overlap_without_blocking_adjacent_periods(): void
    {
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $foreign = $this->period($other);
        $exception = $this->period($teacher, ['specific_date' => '2026-12-18']);
        $payload = ['day_of_week' => 1, 'start_time' => '10:00', 'end_time' => '11:00'];

        $this->postJson(self::PATH, $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']), 'web')
            ->postJson(self::PATH, $payload)->assertForbidden();
        $this->actingAs($teacher, 'web');
        foreach ([
            ['teacher_id' => $other->id, 'specific_date' => '2026-12-18'],
            ['day_of_week' => 7, 'start_time' => '25:00', 'is_available' => 'yes'],
            ['end_time' => '09:59'],
            ['end_time' => '10:00'],
            ['start_time' => '10:00:30', 'end_time' => '11:00:15'],
            ['start_time' => " \t ", 'end_time' => "\u{00A0}"],
        ] as $invalid) {
            $this->postJson(self::PATH, array_replace($payload, $invalid))->assertUnprocessable()
                ->assertJsonValidationErrors(array_keys($invalid));
        }
        $period = $this->postJson(self::PATH, $payload)->assertCreated()
            ->assertJsonPath('data.start_time', '10:00:00')->assertJsonPath('data.is_available', true)->json('data.id');
        $this->assertDatabaseHas('teacher_availabilities', ['id' => $period, 'teacher_id' => $teacher->id]);
        $this->postJson(self::PATH, $payload)->assertConflict();
        $adjacent = $this->postJson(self::PATH, [...$payload, 'start_time' => '11:00', 'end_time' => '12:00'])
            ->assertCreated()->json('data.id');
        $this->patchJson(self::PATH.'/'.$adjacent, ['start_time' => '10:59'])->assertConflict();
        $this->postJson(self::PATH, [...$payload, 'day_of_week' => 0])->assertCreated();
        $disabled = $this->postJson(self::PATH, [...$payload, 'is_available' => false])->assertCreated()->json('data.id');
        $this->patchJson(self::PATH.'/'.$disabled, ['is_available' => true])->assertConflict();
        $this->patchJson(self::PATH.'/'.$period, ['is_available' => false])->assertOk()->assertJsonPath('data.is_available', false);
        $this->patchJson(self::PATH.'/'.$disabled, ['is_available' => true])->assertOk()->assertJsonPath('data.is_available', true);
        $this->patchJson(self::PATH.'/'.$period, ['teacher_id' => $other->id])->assertUnprocessable();
        foreach ([$foreign, $exception] as $id) {
            $this->patchJson(self::PATH.'/'.$id, ['is_available' => false])->assertNotFound();
            $this->deleteJson(self::PATH.'/'.$id)->assertNotFound();
            $this->assertDatabaseHas('teacher_availabilities', ['id' => $id, 'is_available' => true]);
        }
    }

    public function test_edits_disabling_and_deletion_preserve_an_existing_booking(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $topic = DB::table('topics')->insertGetId(['name' => 'موضوع', 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'title' => 'درس',
            'description' => 'وصف', 'price_credits' => 5,
        ]);
        $period = $this->period($teacher);
        $booking = [
            'lesson_id' => $lesson, 'booked_by_id' => $student->id, 'student_id' => $student->id,
            'starts_at' => '2026-12-21 07:00:00', 'ends_at' => '2026-12-21 07:30:00',
            'price_credits' => 5, 'status' => 'confirmed',
        ];
        $bookingId = DB::table('bookings')->insertGetId($booking);

        $this->actingAs($teacher, 'web');
        $path = self::PATH.'/'.$period;
        $this->patchJson($path, ['start_time' => '09:00', 'end_time' => '10:00'])->assertOk();
        $this->patchJson($path, ['is_available' => false])->assertOk();
        $this->deleteJson($path)->assertNoContent();
        $this->assertDatabaseMissing('teacher_availabilities', ['id' => $period]);
        $this->assertDatabaseHas('bookings', ['id' => $bookingId, ...$booking]);
    }
}
