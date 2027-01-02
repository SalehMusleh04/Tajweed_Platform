<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class RetirementMigrationTest extends TestCase
{
    public function test_retirement_preserves_historical_records_and_blocks_pending_transitions(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $this->assertTrue(
            ($connection->getDriverName() === 'sqlite' && $database === ':memory:')
            || ($connection->getDriverName() === 'mysql' && preg_match('/^tajweed_parent_test_[a-f0-9]{12}$/D', $database))
        );
        $this->assertSame([], Schema::getTables($database === ':memory:' ? 'main' : $database));
        $migrations = [
            'database/migrations/2026_12_12_000001_add_parent_account_fields_to_users_table.php',
            'database/migrations/2026_12_12_000002_create_lesson_progress_table.php',
        ];
        $baseline = array_filter(array_map(
            fn ($path) => 'database/migrations/'.basename($path), glob(database_path('migrations/*.php'))
        ), fn ($path) => $path < $migrations[0] && ! str_contains($path, 'create_levels_table'));
        $this->assertSame(0, Artisan::call('migrate', ['--path' => array_values($baseline)]));
        $parent = User::factory()->create(['role' => 'parent', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'parent_id' => $parent->id]);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $topic = DB::table('topics')->insertGetId(['name' => 'تجويد', 'level' => 'تأسيسي']);
        $lesson = DB::table('lessons')->insertGetId([
            'topic_id' => $topic, 'teacher_id' => $teacher->id, 'title' => 'أحكام المد', 'description' => 'تطبيق', 'price_credits' => 4,
        ]);
        $bookingId = DB::table('bookings')->insertGetId([
            'lesson_id' => $lesson, 'booked_by_id' => $parent->id, 'student_id' => $student->id,
            'starts_at' => '2026-12-01 12:00:00', 'ends_at' => '2026-12-01 12:30:00',
            'price_credits' => 4, 'status' => 'completed', 'teacher_feedback' => 'راجع المثال الأول.',
        ]);
        $oldUsers = DB::table('users')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $oldBooking = (array) DB::table('bookings')->find($bookingId);

        $this->assertSame(0, Artisan::call('migrate', ['--path' => $migrations]));
        $columns = array_keys($oldUsers[0]);
        $this->assertSame($oldUsers, DB::table('users')->orderBy('id')->get($columns)->map(fn ($row) => (array) $row)->all());
        $this->assertSame($oldBooking, (array) DB::table('bookings')->find($bookingId));
        $booking = Booking::findOrFail($bookingId);
        $report = $booking->lessonProgress()->create(['understanding_level' => 'good', 'mastery_status' => 'in_progress']);
        $this->assertSame($bookingId, $report->booking->id);
        $this->assertSame($report->id, $booking->lessonProgress->id);
        $this->assertRejected(fn () => $booking->lessonProgress()->create($report->only(['understanding_level', 'mastery_status'])));
        $this->assertRejected(fn () => DB::table('lesson_progress')->where('id', $report->id)->update(['booking_id' => 999999]));
        $this->assertRejected(fn () => $booking->delete());
        $paths = [
            'database/migrations/2026_12_12_000003_add_parent_identity_document_path_to_users_table.php',
            'database/migrations/2026_12_12_000004_add_managed_child_security_fields_to_users_table.php',
        ];
        $this->assertSame(0, Artisan::call('migrate', ['--path' => $paths]));
        $retirement = require database_path('migrations/2026_12_16_120000_retire_delegated_access.php');
        $parent->createToken('historic');
        DB::table('sessions')->insert(['id' => 'historic', 'user_id' => $parent->id, 'payload' => '', 'last_activity' => 0]);
        DB::table('users')->where('id', $student->id)->update(['child_transition' => '{}']);
        $this->assertBlocked(fn () => $retirement->up(), 'unfinished account transitions');
        $this->assertDatabaseHas('sessions', ['id' => 'historic']);
        DB::table('users')->where('id', $student->id)->update(['child_transition' => null]);
        $retirement->up();

        $this->assertDatabaseHas('users', ['id' => $parent->id, 'role' => 'parent', 'status' => 'inactive']);
        $this->assertDatabaseHas('users', ['id' => $student->id, 'parent_id' => $parent->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'historic']);
        $this->assertSame(0, $parent->tokens()->count());
        $this->assertFalse(Schema::hasColumn('users', 'parent_pin'));
        $this->assertSame($oldBooking, (array) DB::table('bookings')->find($bookingId));
        $this->assertSame($report->id, $booking->fresh()->lessonProgress->id);
        $this->assertSame(1, LessonProgress::count());
    }

    private function assertRejected(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected a database constraint violation.');
        } catch (QueryException $failure) {
            $this->assertSame('23000', $failure->errorInfo[0]);
        }
    }

    private function assertBlocked(callable $operation, string $reason): void
    {
        try {
            $operation();
            $this->fail('Expected rollback to be blocked.');
        } catch (RuntimeException $failure) {
            $this->assertStringContainsString($reason, $failure->getMessage());
        }
    }
}
