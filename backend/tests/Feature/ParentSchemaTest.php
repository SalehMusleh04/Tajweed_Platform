<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ParentSchemaTest extends TestCase
{
    public function test_parent_and_progress_migrations_preserve_existing_data_and_guard_rollback(): void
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
        $admin = User::factory()->create(['role' => 'admin']);
        $parent = User::factory()->create(['role' => 'parent']);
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
        $this->assertNull($teacher->fresh()->verification_status);
        $this->assertNull($parent->fresh()->verification_status);
        $this->assertFalse($student->isManagedChild());
        $this->assertTrue($student->hasIndependentCredentials());
        $this->assertSame($parent->id, $student->parent->id);
        $childFields = ['role' => 'student', 'parent_id' => $parent->id, 'email' => null, 'password' => null];
        $children = User::factory()->count(2)->create($childFields);
        $this->assertTrue($children[0]->isManagedChild());
        $this->assertFalse($children[0]->hasIndependentCredentials());
        $this->assertSame(3, $parent->children()->count());
        $this->assertRejected(fn () => User::factory()->create(['email' => $student->email]));
        $parent->fill(['parent_pin' => '111111', 'verification_status' => 'approved']);
        $this->assertFalse($parent->isDirty());
        $parent->forceFill(['parent_pin' => '123456', 'verification_status' => 'approved', 'verified_by' => $admin->id])->save();
        $this->assertTrue(Hash::check('123456', $parent->parent_pin));
        $this->assertArrayNotHasKey('parent_pin', $parent->toArray());
        $this->assertSame($admin->id, $parent->verifier->id);
        $this->assertRejected(fn () => DB::table('users')->where('id', $parent->id)->update(['verified_by' => 999999]));

        $booking = Booking::findOrFail($bookingId);
        $report = $booking->lessonProgress()->create(['understanding_level' => 'good', 'mastery_status' => 'in_progress']);
        $this->assertSame($bookingId, $report->booking->id);
        $this->assertSame($report->id, $booking->lessonProgress->id);
        $this->assertRejected(fn () => $booking->lessonProgress()->create($report->only(['understanding_level', 'mastery_status'])));
        $this->assertRejected(fn () => DB::table('lesson_progress')->where('id', $report->id)->update(['booking_id' => 999999]));
        $this->assertRejected(fn () => $booking->delete());
        $progressMigration = require base_path($migrations[1]);
        $usersMigration = require base_path($migrations[0]);
        $this->assertBlocked(fn () => $progressMigration->down(), 'lesson progress');
        $this->assertBlocked(fn () => $usersMigration->down(), 'nullable credentials');
        $this->assertSame(1, LessonProgress::count());
        $this->assertSame(2, User::whereNull('email')->count());

        $report->delete();
        User::whereKey($children->modelKeys())->forceDelete();
        $parent->forceFill(['parent_pin' => null, 'verification_status' => null, 'verified_by' => null])->save();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $migrations]));
        $this->assertFalse(Schema::hasTable('lesson_progress'));
        $this->assertFalse(Schema::hasColumn('users', 'parent_pin'));
        $this->assertSame($oldBooking, (array) DB::table('bookings')->find($bookingId));
        $this->assertRejected(fn () => User::factory()->create($childFields));
        $this->assertRejected(fn () => User::factory()->create(['email' => $student->email]));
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
