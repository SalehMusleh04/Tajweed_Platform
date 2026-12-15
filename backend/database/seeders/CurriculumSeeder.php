<?php

namespace Database\Seeders;

use App\Models\Topic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CurriculumSeeder extends Seeder
{
    private const LEVEL_SEEDERS = [
        FoundationCurriculumSeeder::class,
        IntermediateCurriculumSeeder::class,
        AdvancedCurriculumSeeder::class,
    ];

    private const REUSABLE_LEGACY_TOPICS = [
        'أحكام النون الساكنة والتنوين',
        'أحكام المدود',
        'الوقف والابتداء',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $existingTopics = Topic::query()->orderBy('id')->lockForUpdate()
                ->with('curriculumLessons')->get()->keyBy('name');
            $expected = $this->approvedTopics();

            foreach ($existingTopics as $name => $topic) {
                if (! isset($expected[$name])) {
                    throw new RuntimeException("استيراد المنهج متوقف. الموضوع «{$name}» خارج المنهج المعتمد.");
                }

                $level = $expected[$name]['level'];
                if ($topic->level !== $level) {
                    throw new RuntimeException("استيراد المنهج متوقف. مستوى «{$name}» هو «{$topic->level}» والمستوى المعتمد «{$level}».");
                }
            }

            if ($this->matchesApprovedCatalog($existingTopics, $expected)) {
                $this->command?->info('المنهج المعتمد موجود. لم تُعدّل أي سجلات.');

                return;
            }

            $existingNames = $existingTopics->keys()->all();
            $hasOnlyLegacyTopics = count($existingNames) === count(self::REUSABLE_LEGACY_TOPICS)
                && array_diff($existingNames, self::REUSABLE_LEGACY_TOPICS) === []
                && $existingTopics->every(fn (Topic $topic): bool => $topic->curriculumLessons->isEmpty());

            if ($existingTopics->isNotEmpty() && ! $hasOnlyLegacyTopics) {
                throw new RuntimeException('استيراد المنهج متوقف. السجلات الحالية لا تطابق حالة الاستيراد الأول أو المنهج المعتمد كاملًا.');
            }

            $this->call(self::LEVEL_SEEDERS, parameters: ['existingTopics' => $existingTopics->all()]);
        }, attempts: 3);
    }

    private function approvedTopics(): array
    {
        $expected = [];

        foreach (self::LEVEL_SEEDERS as $seeder) {
            foreach ($seeder::TOPICS as $name => $titles) {
                if (isset($expected[$name]) || count($titles) !== count(array_unique($titles))) {
                    throw new RuntimeException("بيانات المنهج تحتوي تكرارًا في الموضوع «{$name}» أو عناوينه.");
                }

                $expected[$name] = ['level' => $seeder::LEVEL, 'titles' => $titles];
            }
        }

        return $expected;
    }

    private function matchesApprovedCatalog(Collection $existingTopics, array $expected): bool
    {
        if ($existingTopics->count() !== count($expected)) {
            return false;
        }

        return $existingTopics->every(function (Topic $topic) use ($expected): bool {
            $titles = $topic->curriculumLessons->pluck('title')->all();
            $approvedTitles = $expected[$topic->name]['titles'];
            sort($titles, SORT_STRING);
            sort($approvedTitles, SORT_STRING);

            return $titles === $approvedTitles;
        });
    }

    public static function seedLevel(string $level, array $topics, array $existingTopics): void
    {
        foreach ($topics as $name => $titles) {
            $topic = $existingTopics[$name] ?? Topic::create(['name' => $name, 'level' => $level]);

            $topic->curriculumLessons()->createMany(
                array_map(fn (string $title): array => ['title' => $title], $titles)
            );
        }
    }
}
