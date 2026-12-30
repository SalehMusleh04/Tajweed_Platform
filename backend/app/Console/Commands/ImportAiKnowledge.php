<?php
namespace App\Console\Commands;

use App\Models\QuranVerse;
use App\Models\TajweedAnnotation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImportAiKnowledge extends Command
{
    protected $signature = 'ai:import-knowledge {--verses=} {--annotations=} {--source-version=} {--checksum=}';
    protected $description = 'Import verified Quran and Tajweed knowledge files idempotently';

    public function handle(): int
    {
        $verseFile = $this->option('verses');
        $annotationFile = $this->option('annotations');
        $version = (string) $this->option('source-version');
        if (!$verseFile || !$version || !is_file($verseFile)) return $this->failImport('A verified verse file and source version are required.');
        if ($this->option('checksum') && !hash_equals(strtolower((string) $this->option('checksum')), hash_file('sha256', $verseFile))) return $this->failImport('Verse checksum mismatch.');
        $verses = json_decode((string) file_get_contents($verseFile), true, 512, JSON_THROW_ON_ERROR);
        $seen = []; $surahs = []; $rows = [];
        foreach ($verses as $row) {
            $surah = (int) ($row['surah_number'] ?? 0); $ayah = (int) ($row['verse_number'] ?? 0);
            if ($surah < 1 || $surah > 114 || $ayah < 1 || !is_string($row['text_uthmani'] ?? null) || isset($seen["$surah:$ayah"])) return $this->failImport('Invalid or duplicate verse identifier.');
            $seen["$surah:$ayah"] = true; $surahs[$surah] = true;
            $rows[] = ['surah_number'=>$surah,'verse_number'=>$ayah,'juz'=>isset($row['juz'])?(int)$row['juz']:null,'text_uthmani'=>$row['text_uthmani'],'text_normalized'=>self::normalize($row['text_uthmani']),'source_version'=>$version,'attribution'=>(string)($row['attribution']??'Tanzil Project'),'source_checksum'=>$this->option('checksum'),'created_at'=>now(),'updated_at'=>now()];
        }
        if (count($surahs) !== 114) return $this->failImport('All 114 surahs are required.');
        $annotations = $annotationFile ? json_decode((string) file_get_contents($annotationFile), true, 512, JSON_THROW_ON_ERROR) : [];
        if ($annotations !== [] && config('ai_tajweed.approved_groups') === []) return $this->failImport('Tajweed group mapping is not approved.');
        DB::transaction(function () use ($rows, $annotations, $version): void {
            foreach ($rows as $row) { QuranVerse::updateOrCreate(['surah_number'=>$row['surah_number'],'verse_number'=>$row['verse_number']], $row); }
            foreach ($annotations as $row) {
                $verse = QuranVerse::where(['surah_number'=>(int)$row['surah_number'],'verse_number'=>(int)$row['verse_number']])->firstOrFail();
                $start=(int)$row['start_offset']; $end=(int)$row['end_offset'];
                if ($start < 0 || $end <= $start || $end > Str::length($verse->text_uthmani)) throw new RuntimeException('Annotation offset is outside the exact verse text.');
                if (!in_array($row['group_key'], config('ai_tajweed.approved_groups'), true)) throw new RuntimeException('Unmapped Tajweed group.');
                TajweedAnnotation::updateOrCreate(['quran_verse_id'=>$verse->id,'start_offset'=>$start,'end_offset'=>$end,'rule_key'=>$row['rule_key']], ['group_key'=>$row['group_key'],'source_version'=>$version,'source_reference'=>(string)$row['source_reference']]);
            }
        });
        $this->info('Imported '.count($rows).' verses and '.count($annotations).' annotations.'); return self::SUCCESS;
    }
    private function failImport(string $message): int { $this->error($message); return self::FAILURE; }
    private static function normalize(string $text): string { return preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', trim($text)); }
}
