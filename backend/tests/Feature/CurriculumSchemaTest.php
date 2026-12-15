<?php

namespace Tests\Feature;

use App\Models\CurriculumLesson;
use App\Models\Lesson;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\LessonSeeder;
use Database\Seeders\TopicSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CurriculumSchemaTest extends TestCase
{
    private const MIGRATIONS = [
        'database/migrations/2026_12_11_000002_create_curriculum_lessons_table.php',
        'database/migrations/2026_12_11_000003_add_curriculum_lesson_id_to_lessons_table.php',
    ];

    public function test_curriculum_migrations_preserve_history_and_enforce_references(): void
    {
        $this->migrateBaseline();

        $teacher = $this->user('teacher');
        $student = $this->user('student');
        $topic = Topic::create(['name' => 'أحكام المدود', 'level' => 'تكميلي']);
        $other = Topic::create(['name' => 'صفات الحروف', 'level' => 'تأسيسي']);
        $offering = [
            'teacher_id' => $teacher,
            'topic_id' => $topic->id,
            'title' => 'Legacy title',
            'duration_minutes' => 35,
            'price_credits' => '12.34',
            'description' => 'Legacy description',
            'status' => 'approved',
        ];
        $legacy = DB::table('lessons')->insertGetId($offering);
        DB::table('lessons')->insert($offering);
        $this->createBookingHistory($teacher, $student, $legacy);
        $history = $this->history();

        $this->artisan('migrate', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $this->assertSame($history, $this->history());
        $this->assertSame(2, Lesson::whereNull('curriculum_lesson_id')->count());
        $this->assertNull(Lesson::findOrFail($legacy)->curriculumLesson);
        $this->assertFalse(Schema::hasTable('levels'));

        $title = 'المد الطبيعي';
        $curriculum = $topic->curriculumLessons()->create(['title' => $title, 'is_active' => true]);
        $otherCurriculum = $other->curriculumLessons()->create(['title' => $title]);
        $this->assertIntegrityViolation(fn () => $topic->curriculumLessons()->create(['title' => $title]));
        $this->assertSame($topic->id, $curriculum->topic->id);

        $offering = array_replace($offering, [
            'curriculum_lesson_id' => $curriculum->id,
            'title' => $title,
            'duration_minutes' => 30,
        ]);
        $this->assertIntegrityViolation(fn () => DB::table('lessons')->insert(
            array_replace($offering, ['topic_id' => $other->id])
        ));
        $this->assertIntegrityViolation(fn () => DB::table('lessons')->insert(
            array_replace($offering, ['curriculum_lesson_id' => $curriculum->id + 100])
        ));
        $linked = DB::table('lessons')->insertGetId($offering);
        DB::table('lessons')->insert(array_replace($offering, ['duration_minutes' => 45]));
        $this->assertIntegrityViolation(fn () => DB::table('lessons')->insert($offering));
        $this->assertSame($curriculum->id, Lesson::findOrFail($linked)->curriculumLesson->id);
        $this->assertSame(2, $curriculum->lessons()->count());

        $otherCurriculum->update(['title' => 'عنوان آخر']);
        $this->assertIntegrityViolation(fn () => $curriculum->delete());
        $this->assertIntegrityViolation(fn () => CurriculumLesson::whereKey($curriculum->id)
            ->update(['topic_id' => $other->id]));
        $this->assertIntegrityViolation(fn () => $other->delete());
        $this->assertIntegrityViolation(fn () => Lesson::findOrFail($legacy)->delete());
        $curriculum->update(['is_active' => false]);
        $this->assertFalse($curriculum->refresh()->is_active);
        $this->assertSame('approved', Lesson::findOrFail($linked)->status);

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('curriculum_lessons'));
        $this->assertFalse(Schema::hasColumn('lessons', 'curriculum_lesson_id'));
        $this->assertSame($history, $this->history());
        $this->assertIntegrityViolation(fn () => Lesson::findOrFail($legacy)->delete());
    }

    public function test_curriculum_import_is_atomic_and_respects_admin_changes(): void
    {
        $this->migrateBaseline();
        $this->artisan('migrate', ['--path' => self::MIGRATIONS])->assertSuccessful();

        CurriculumLesson::creating(function (CurriculumLesson $lesson): void {
            if ($lesson->title === 'أحكام همزتي الوصل والقطع') {
                throw new RuntimeException('Simulated failure in the last level.');
            }
        });
        try {
            $this->assertImportRefused('Simulated failure in the last level.');
        } finally {
            CurriculumLesson::getEventDispatcher()->forget('eloquent.creating: '.CurriculumLesson::class);
        }
        $this->assertSame(0, Topic::count());
        $this->assertSame(0, CurriculumLesson::count());

        $this->importCurriculum();
        $this->assertApprovedCatalog();
        $this->assertIntegrityViolation(fn () => Topic::create([
            'name' => 'أحكام المدود', 'level' => 'متقدم',
        ]));

        $topic = Topic::where('name', 'أحكام المدود')->firstOrFail();
        $topic->update(['description' => 'وصف الأدمن', 'is_active' => false]);
        $lesson = $topic->curriculumLessons()->firstOrFail();
        $lesson->update(['is_active' => false]);
        $this->importCurriculum();
        $this->assertApprovedCatalog();
        $this->assertSame('وصف الأدمن', $topic->refresh()->description);
        $this->assertFalse($topic->is_active);
        $this->assertFalse($lesson->refresh()->is_active);

        $originalTitle = $lesson->title;
        $lesson->update(['title' => 'عنوان عدّله الأدمن']);
        $this->assertImportRefused('لا تطابق حالة الاستيراد الأول');
        $this->assertFalse($topic->curriculumLessons()->where('title', $originalTitle)->exists());
        $this->assertSame('عنوان عدّله الأدمن', $lesson->refresh()->title);

        $lesson->delete();
        $this->assertImportRefused('لا تطابق حالة الاستيراد الأول');
        $this->assertSame(54, CurriculumLesson::count());

        $renamedTopic = Topic::where('name', 'مدخل إلى علم التجويد')->firstOrFail();
        $renamedTopic->update(['name' => 'اسم عدّله الأدمن']);
        $this->assertImportRefused('اسم عدّله الأدمن');
        $this->assertFalse(Topic::where('name', 'مدخل إلى علم التجويد')->exists());
        $renamedTopic->curriculumLessons()->delete();
        $renamedTopic->delete();
        $this->assertImportRefused('لا تطابق حالة الاستيراد الأول');
        $this->assertSame(13, Topic::count());
    }

    public function test_prepared_legacy_import_preserves_offerings_and_booking_history(): void
    {
        $this->migrateBaseline();
        $this->artisan('migrate', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $teacher = $this->user('teacher');
        $student = $this->user('student');
        DB::table('teacher_profiles')->insert(['user_id' => $teacher, 'approval_status' => 'approved']);
        $noon = Topic::create(['name' => 'أحكام النون الساكنة والتنوين', 'level' => 'تكميلي']);
        $unused = Topic::create(['name' => 'القلقلة', 'level' => 'تكميلي']);
        $madd = Topic::create(['name' => 'أحكام المدود', 'level' => 'تكميلي']);
        $outdated = Topic::create(['name' => 'مخارج الحروف وصفاتها', 'level' => 'تأسيسي']);
        $waqf = Topic::create([
            'name' => 'الوقف والابتداء', 'level' => 'متقدم', 'description' => 'وصف محفوظ', 'is_active' => false,
        ]);

        foreach ([30, 60, 45, 30, 60, 45, 35] as $index => $duration) {
            $lessonId = DB::table('lessons')->insertGetId([
                'teacher_id' => $teacher, 'topic_id' => $duration === 35 ? $noon->id : $madd->id,
                'title' => $index === 0 ? 'تعلم أحكام المدود' : 'Legacy offering '.($index + 1),
                'duration_minutes' => $duration,
                'price_credits' => '12.34', 'description' => 'Legacy description', 'status' => 'approved',
            ]);
            if ($index === 0) {
                $this->createBookingHistory($teacher, $student, $lessonId);
            }
        }

        $this->assertImportRefused('مستوى «أحكام النون الساكنة والتنوين»');
        $this->assertSame(0, CurriculumLesson::count());

        // Simulate only the approved preparation strategy on this isolated fixture.
        $noon->update(['level' => 'تأسيسي']);
        $madd->update(['level' => 'تأسيسي']);
        $this->assertImportRefused('الموضوع «القلقلة» خارج المنهج المعتمد');
        $this->assertSame(0, CurriculumLesson::count());
        $unused->delete();
        $outdated->delete();
        $legacyIds = Lesson::orderBy('id')->pluck('id')->all();
        $legacyTopicIds = [$noon->id, $madd->id, $waqf->id];
        $history = $this->history($legacyIds, $legacyTopicIds);
        $this->importCurriculum();
        $this->assertApprovedCatalog();
        $this->assertSame($legacyIds, Lesson::whereNull('curriculum_lesson_id')->orderBy('id')->pluck('id')->all());
        $this->assertSame(7, Lesson::count());
        $this->assertSame($waqf->id, Topic::where('name', $waqf->name)->firstOrFail()->id);
        $this->assertFalse($waqf->refresh()->is_active);
        $this->assertSame('وصف محفوظ', $waqf->description);

        $this->assertSame(0, Artisan::call('db:seed', ['--class' => TopicSeeder::class]));
        $this->assertSame(0, Artisan::call('db:seed', ['--class' => LessonSeeder::class]));
        $this->assertApprovedCatalog();
        $this->assertSame(7, Lesson::count());
        $this->assertSame($history, $this->history($legacyIds, $legacyTopicIds));
    }

    private function migrateBaseline(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $this->assertTrue(
            ($connection->getDriverName() === 'sqlite' && $database === ':memory:')
            || ($connection->getDriverName() === 'mysql' && preg_match('/^tajweed_curriculum_test_[a-f0-9]{12}$/D', $database)),
            'Use an isolated curriculum schema test database.'
        );
        $schema = $connection->getDriverName() === 'sqlite' ? 'main' : $database;
        $this->assertSame([], Schema::getTables($schema), 'Start with an empty test database.');

        // The obsolete migration is held pending confirmation of its deployment history.
        $obsolete = 'database/migrations/2026_12_03_000001_create_levels_table.php';
        $baseline = array_map(
            fn (string $path): string => 'database/migrations/'.basename($path),
            glob(database_path('migrations/*.php'))
        );
        $baseline = array_filter($baseline, fn (string $path): bool => $path < self::MIGRATIONS[0] && $path !== $obsolete);
        $this->artisan('migrate', ['--path' => array_values($baseline)])->assertSuccessful();
    }

    private function importCurriculum(): void
    {
        $this->assertSame(0, Artisan::call('db:seed', ['--class' => 'CurriculumSeeder']));
    }

    private function assertImportRefused(string $reason): void
    {
        try {
            Artisan::call('db:seed', ['--class' => CurriculumSeeder::class]);
            $this->fail('Expected the curriculum import to stop.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($reason, $exception->getMessage());
        }
    }

    private function assertApprovedCatalog(): void
    {
        $this->assertSame(14, Topic::count());
        $this->assertSame(55, CurriculumLesson::count());
        foreach (['تأسيسي' => [4, 19], 'تكميلي' => [5, 20], 'متقدم' => [5, 16]] as $level => [$topics, $titles]) {
            $this->assertSame($topics, Topic::where('level', $level)->count());
            $this->assertSame($titles, CurriculumLesson::whereRelation('topic', 'level', $level)->count());
        }

        $catalog = Topic::with('curriculumLessons')->get()->sortBy('name', SORT_STRING)
            ->map(fn (Topic $topic): array => [
                $topic->name, $topic->level, $topic->curriculumLessons->pluck('title')->sort(SORT_STRING)->values()->all(),
            ])->values()->all();
        // Digest of the approved UTF-8 topic names, levels and titles, sorted by name and title.
        $this->assertSame('26ecd56962d4124a2571afdffd6b08fb3f242ed396408258e435a500eed6ab5c',
            hash('sha256', json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
    }

    private function user(string $role): int
    {
        return DB::table('users')->insertGetId([
            'first_name' => 'Curriculum',
            'last_name' => 'Test',
            'email' => "$role@example.test",
            'role' => $role,
            'date_of_birth' => '2000-01-01',
            'password' => 'unused-test-password',
        ]);
    }

    private function createBookingHistory(int $teacher, int $student, int $lesson): void
    {
        $date = '2026-11-01 12:00:00';
        $plan = DB::table('subscription_plans')->insertGetId([
            'name' => 'Test plan', 'price_jod' => 10, 'credits' => 20,
        ]);
        $subscription = DB::table('subscriptions')->insertGetId([
            'owner_id' => $student, 'plan_id' => $plan, 'credits_total' => 20,
            'starts_at' => $date, 'expires_at' => '2026-12-01 12:00:00',
        ]);
        DB::table('payments')->insert([
            'payer_id' => $student, 'plan_id' => $plan, 'subscription_id' => $subscription,
            'amount' => 10, 'status' => 'succeeded',
        ]);
        $booking = DB::table('bookings')->insertGetId([
            'booked_by_id' => $student, 'student_id' => $student, 'lesson_id' => $lesson,
            'subscription_id' => $subscription, 'starts_at' => $date,
            'ends_at' => '2026-11-01 12:35:00', 'price_credits' => 12.34, 'status' => 'completed',
        ]);
        DB::table('reviews')->insert([
            'booking_id' => $booking, 'reviewer_id' => $student, 'teacher_id' => $teacher, 'rating' => 5,
        ]);
    }

    private function history(array $legacyIds = [1, 2], ?array $topicIds = null): array
    {
        $columns = [
            'id', 'teacher_id', 'topic_id', 'title', 'duration_minutes', 'description', 'price_credits',
            'is_active', 'status', 'rejection_reason', 'created_at', 'updated_at',
        ];
        $history = ['lessons' => DB::table('lessons')->whereIn('id', $legacyIds)->orderBy('id')->get($columns)->toArray()];

        $history['topics'] = DB::table('topics')
            ->when($topicIds !== null, fn ($query) => $query->whereIn('id', $topicIds))
            ->orderBy('id')->get()->toArray();
        foreach (['bookings', 'reviews', 'subscriptions', 'payments'] as $table) {
            $history[$table] = DB::table($table)->orderBy('id')->get()->toArray();
        }

        return json_decode(json_encode($history, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertIntegrityViolation(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected an integrity constraint violation.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
        }
    }
}
