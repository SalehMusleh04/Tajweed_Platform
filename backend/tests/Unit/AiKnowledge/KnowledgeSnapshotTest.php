<?php

namespace Tests\Unit\AiKnowledge;

use App\Services\AiKnowledge\KnowledgeSnapshot;
use FilesystemIterator;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class KnowledgeSnapshotTest extends TestCase
{
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($iterator as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($directory);
        }

        parent::tearDown();
    }

    public function test_pinned_snapshot_validates_all_verses_candidates_and_eligibility(): void
    {
        $result = (new KnowledgeSnapshot)->validate();

        $this->assertTrue($result['valid'], json_encode($result['errors']));
        $this->assertSame(114, $result['quran']['surah_count']);
        $this->assertSame(6236, $result['quran']['verse_count']);
        $this->assertSame(32, $result['pilot']['verse_count']);
        $this->assertSame(118, $result['pilot']['candidate_count']);
        $this->assertSame(['suitable' => 117, 'unsuitable' => 1], $result['pilot']['decision_counts']);
        $this->assertSame(['pending_review' => 118], $result['pilot']['review_status_counts']);
        $this->assertSame(117, $result['eligibility']['eligible_count']);
        $this->assertSame(['reviewer_unsuitable' => 1], $result['eligibility']['excluded_counts']);
        $this->assertTrue($result['pilot']['ruling_snapshot_valid']);
    }

    public function test_internal_reference_lookup_preserves_exact_source_text_outside_pilot_too(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $pilotVerse = $snapshot->findVerse(108, 1);
        $outsidePilotVerse = $snapshot->findVerse(2, 2);

        $this->assertIsArray($pilotVerse);
        $this->assertSame(108, $pilotVerse['surah_number']);
        $this->assertSame(1, $pilotVerse['ayah_number']);
        $this->assertSame($outsidePilotVerse['text_uthmani'], $snapshot->findVerse(2, 2)['text_uthmani']);
        $this->assertNull($snapshot->findVerse(0, 1));
        $this->assertNull($snapshot->findVerse(115, 1));
        $this->assertNull($snapshot->findVerse(2, 0));
    }

    public function test_code_point_slicing_preserves_combining_marks_and_supplementary_characters(): void
    {
        $text = "ر\u{0651}😀";

        $this->assertSame("\u{0651}😀", KnowledgeSnapshot::sliceCodePoints($text, 1, 3));
        $this->assertSame(2, mb_strlen(KnowledgeSnapshot::sliceCodePoints($text, 1, 3), 'UTF-8'));
    }

    public function test_valid_overlapping_occurrences_are_not_misclassified_as_duplicates(): void
    {
        $result = (new KnowledgeSnapshot)->validate();
        $errorCodes = array_column($result['errors'], 'code');

        $this->assertTrue($result['valid'], json_encode($result['errors']));
        $this->assertNotContains('duplicate_occurrence_identity', $errorCodes);
        $this->assertNotContains('candidate_target_mismatch', $errorCodes);
    }

    public function test_pilot_checksum_failure_does_not_invalidate_independent_quran_lookup(): void
    {
        $snapshot = new KnowledgeSnapshot([], ['pilot' => str_repeat('0', 64)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertSame('invalid', $result['sources']['pilot']['status']);
        $this->assertSame('valid', $result['sources']['quran']['status']);
        $this->assertNotNull($snapshot->findVerse(2, 2));
        $this->assertSame('checksum_mismatch', $result['sources']['pilot']['code']);
    }

    public function test_missing_quran_blocks_dependent_reference_lookup(): void
    {
        $missing = $this->temporaryFile('missing-quran.txt', '');
        unlink($missing);
        $snapshot = new KnowledgeSnapshot(['quran' => $missing]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertSame('source_missing', $result['sources']['quran']['code']);
        $this->assertNull($snapshot->findVerse(108, 1));
    }

    public function test_quran_checksum_failure_blocks_dependent_reference_lookup(): void
    {
        $snapshot = new KnowledgeSnapshot([], ['quran' => str_repeat('0', 64)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertSame('invalid', $result['sources']['quran']['status']);
        $this->assertSame('checksum_mismatch', $result['sources']['quran']['code']);
        $this->assertNull($snapshot->findVerse(108, 1));
    }

    public function test_invalid_utf8_is_rejected_even_when_fixture_hash_is_pinned(): void
    {
        $path = $this->temporaryFile('invalid-utf8.txt', "\xFF");
        $snapshot = new KnowledgeSnapshot(['quran' => $path], ['quran' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertSame('invalid_utf8', $result['sources']['quran']['code']);
    }

    public function test_invalid_pilot_json_is_reported_without_database_access(): void
    {
        $path = $this->temporaryFile('invalid-pilot.json', '{"groups":');
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertSame('invalid_json', $result['sources']['pilot']['code']);
        $this->assertSame('valid', $result['sources']['quran']['status']);
    }

    public function test_duplicate_tanzil_reference_is_rejected(): void
    {
        $source = file_get_contents(base_path('storage/app/ai-knowledge/quran-uthmani.txt'));
        $firstRecord = preg_match('/^\d+\|\d+\|.+$/mu', $source, $match) ? $match[0] : '';
        $this->assertNotSame('', $firstRecord);
        $path = $this->temporaryFile('duplicate-quran.txt', $source.PHP_EOL.$firstRecord.PHP_EOL);
        $snapshot = new KnowledgeSnapshot(['quran' => $path], ['quran' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertContains('duplicate_verse_reference', array_column($result['errors'], 'code'));
        $this->assertSame('invalid', $result['sources']['quran']['status']);
    }

    public function test_malformed_tanzil_record_is_rejected(): void
    {
        $source = file_get_contents(base_path('storage/app/ai-knowledge/quran-uthmani.txt'));
        $source = preg_replace('/^1\|1\|.*$/mu', 'not-a-verse-record', $source, 1);
        $path = $this->temporaryFile('malformed-quran.txt', $source);
        $snapshot = new KnowledgeSnapshot(['quran' => $path], ['quran' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertContains('malformed_verse_line', array_column($result['errors'], 'code'));
    }

    public function test_candidate_target_mismatch_is_rejected_without_repair(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['target_text'] = 'not-the-source';
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['span']['text'] = 'not-the-source';
        $path = $this->temporaryFile('bad-target.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertContains('candidate_target_mismatch', array_column($result['errors'], 'code'));
        $this->assertFalse($result['pilot']['ruling_snapshot_valid']);
        $this->assertSame('not-the-source', $pilot['groups'][0]['ayahs'][0]['candidates'][0]['target_text']);
    }

    public function test_duplicate_candidate_id_is_rejected(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][1]['candidate_id'] = $pilot['groups'][0]['ayahs'][0]['candidates'][0]['candidate_id'];
        $path = $this->temporaryFile('duplicate-id.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertContains('duplicate_candidate_id', array_column($result['errors'], 'code'));
    }

    public function test_unknown_rule_id_is_rejected(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['rule_id'] = 'not-in-catalog.1';
        $path = $this->temporaryFile('unknown-rule.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertContains('unknown_rule_id', array_column($result['errors'], 'code'));
    }

    public function test_out_of_range_candidate_span_is_rejected(): void
    {
        $pilot = $this->readPilot();
        $candidate = &$pilot['groups'][0]['ayahs'][0]['candidates'][0];
        $candidate['span']['start_code_point'] = 5000;
        $candidate['span']['end_code_point'] = 5001;
        $candidate['span']['text'] = 'x';
        $candidate['target_text'] = 'x';
        $path = $this->temporaryFile('out-of-range.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertContains('candidate_span_out_of_range', array_column($result['errors'], 'code'));
    }

    public function test_incorrect_word_association_is_rejected(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['word_text'] = 'not-a-word-in-this-ayah';
        $path = $this->temporaryFile('wrong-word.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertContains('candidate_word_association_invalid', array_column($result['errors'], 'code'));
    }

    public function test_unknown_reviewer_decision_is_rejected_and_not_eligible(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['reviewer_decision'] = 'approved';
        $path = $this->temporaryFile('unknown-decision.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertContains('reviewer_decision_invalid', array_column($result['errors'], 'code'));
        $this->assertLessThan(117, $result['eligibility']['eligible_count']);
    }

    public function test_null_reviewer_decision_is_distinct_from_pending_status_and_excluded(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['reviewer_decision'] = null;
        $path = $this->temporaryFile('null-decision.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertSame(1, $result['pilot']['decision_counts']['null']);
        $this->assertSame(118, $result['pilot']['review_status_counts']['pending_review']);
        $this->assertSame(116, $result['eligibility']['eligible_count']);
        $this->assertSame(1, $result['eligibility']['excluded_counts']['reviewer_decision_missing_or_unknown']);
    }

    public function test_pilot_source_identity_mismatch_blocks_all_candidate_eligibility(): void
    {
        $pilot = $this->readPilot();
        $pilot['source']['sha256'] = str_repeat('0', 64);
        $path = $this->temporaryFile('wrong-edition.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertContains('pilot_quran_identity_mismatch', array_column($result['errors'], 'code'));
        $this->assertFalse($result['pilot']['ruling_snapshot_valid']);
        $this->assertSame(0, $result['eligibility']['eligible_count']);
        $this->assertSame(118, $result['eligibility']['excluded_counts']['source_identity_or_profile_mismatch']);
    }

    public function test_nonstable_catalog_rule_is_excluded_without_invalidating_structural_snapshot(): void
    {
        $pilot = $this->readPilot();
        $ruleId = $pilot['groups'][0]['ayahs'][0]['candidates'][0]['rule_id'];
        $catalog = json_decode(
            file_get_contents(base_path('storage/app/ai-knowledge/quran-ws/tajweed-rules-v0.4.3.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        foreach ($catalog['rules'] as &$rule) {
            if ($rule['id'] === $ruleId) {
                $rule['status'] = 'disabled';
            }
        }
        unset($rule);
        $path = $this->temporaryFile('disabled-rule.json', json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['catalog' => $path], ['catalog' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertTrue($result['valid'], json_encode($result['errors']));
        $this->assertGreaterThan(0, $result['eligibility']['excluded_counts']['rule_status_not_stable']);
        $this->assertLessThan(117, $result['eligibility']['eligible_count']);
    }

    public function test_candidate_id_suffix_is_not_interpreted_as_an_offset(): void
    {
        $pilot = $this->readPilot();
        $pilot['groups'][0]['ayahs'][0]['candidates'][0]['candidate_id'] .= ':offset-looking-suffix';
        $path = $this->temporaryFile('opaque-candidate-id.json', json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $snapshot = new KnowledgeSnapshot(['pilot' => $path], ['pilot' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertTrue($result['valid'], json_encode($result['errors']));
        $this->assertSame(117, $result['eligibility']['eligible_count']);
    }

    public function test_catalog_schema_json_failure_blocks_tajweed_but_not_quran_lookup(): void
    {
        $path = $this->temporaryFile('invalid-schema.json', '{"not":"schema"}');
        $snapshot = new KnowledgeSnapshot(['schema' => $path], ['schema' => hash_file('sha256', $path)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertNotNull($snapshot->findVerse(2, 2));
        $this->assertSame('valid', $result['sources']['quran']['status']);
        $this->assertSame('invalid', $result['sources']['schema']['status']);
    }

    public function test_catalog_checksum_failure_does_not_invalidate_quran_lookup(): void
    {
        $snapshot = new KnowledgeSnapshot([], ['catalog' => str_repeat('0', 64)]);
        $result = $snapshot->validate();

        $this->assertFalse($result['valid']);
        $this->assertSame('invalid', $result['sources']['catalog']['status']);
        $this->assertSame('valid', $result['sources']['quran']['status']);
        $this->assertNotNull($snapshot->findVerse(2, 2));
        $this->assertSame('checksum_mismatch', $result['sources']['catalog']['code']);
    }

    public function test_validation_artisan_command_runs_without_database_migrations(): void
    {
        $queryCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$queryCount): void {
            $queryCount++;
        });
        $exitCode = Artisan::call('ai-knowledge:validate');

        $this->assertSame(0, $exitCode, Artisan::output());
        $this->assertSame(0, $queryCount);
    }

    private function readPilot(): array
    {
        return json_decode(
            file_get_contents(base_path('../reports/pilot-tajweed-review.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    private function temporaryFile(string $name, string $contents): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tajweed-knowledge-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700, true);
        $this->temporaryDirectories[] = $directory;
        $path = $directory.DIRECTORY_SEPARATOR.$name;
        file_put_contents($path, $contents);

        return $path;
    }
}
