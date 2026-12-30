<?php

namespace Tests\Unit\AiKnowledge;

use App\Services\AiKnowledge\DeterministicRetrievalService;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeterministicRetrievalServiceTest extends TestCase
{
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_exact_verse_and_bounded_range_preserve_source_text_outside_pilot(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $verse = $service->verse(2, 2);
        $range = $service->verseRange(2, 1, 2);

        $this->assertSame('found', $verse['status']);
        $this->assertSame((new KnowledgeSnapshot)->findVerse(2, 2)['text_uthmani'], $verse['verse']['text_uthmani']);
        $this->assertSame('outside_pilot', $verse['coverage']['status']);
        $this->assertSame('outside_pilot', $verse['reference_scope']);
        $this->assertSame('available', $verse['knowledge_availability']['status']);
        $this->assertSame('text_found', $verse['retrieval_status']);
        $this->assertNull($verse['match_count']);
        $this->assertSame('found', $range['status']);
        $this->assertCount(2, $range['verses']);
        $this->assertSame(['outside_pilot', 'outside_pilot'], array_column($range['coverage'], 'status'));
    }

    public function test_by_verse_returns_all_eligible_occurrences_and_preserves_overlapping_rules(): void
    {
        $result = (new DeterministicRetrievalService(new KnowledgeSnapshot))->byVerse(112, 3);
        $ids = array_column($result['occurrences'], 'candidate_id');

        $this->assertSame('found', $result['status']);
        $this->assertSame('in_pilot', $result['reference_scope']);
        $this->assertSame('available', $result['knowledge_availability']['status']);
        $this->assertSame('matches_found', $result['retrieval_status']);
        $this->assertSame(count($ids), $result['match_count']);
        $this->assertContains('112:3:izhar-shafawi-meem.1:16:2', $ids);
        $this->assertContains('112:3:madd-tabee-kalimi.2:19:3', $ids);
        $this->assertSame(16, $result['occurrences'][1]['span']['start_code_point']);
        $this->assertSame(21, $result['occurrences'][1]['span']['end_code_point']);
        $this->assertSame(19, $result['occurrences'][2]['span']['start_code_point']);
        $this->assertSame(22, $result['occurrences'][2]['span']['end_code_point']);
        $this->assertGreaterThan($result['occurrences'][2]['span']['start_code_point'], $result['occurrences'][1]['span']['end_code_point']);
        $this->assertNotContains('112:4:madd-tabee-kalimi.2:22:3', $ids);
        $this->assertCount(count($ids), array_unique($ids));
        $this->assertSame($ids, $this->sortedCandidateIds($result['occurrences']));
    }

    public function test_by_verse_range_is_inclusive_stable_and_orders_by_ayah_then_span(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $first = $service->byVerseRange(108, 1, 3);
        $second = $service->byVerseRange(108, 1, 3);

        $this->assertSame('found', $first['status']);
        $this->assertSame('in_pilot', $first['reference_scope']);
        $this->assertCount(3, $first['verses']);
        $this->assertGreaterThan(0, $first['match_count']);
        $this->assertSame(array_column($first['occurrences'], 'candidate_id'), array_column($second['occurrences'], 'candidate_id'));
        $this->assertSame(array_column($first['occurrences'], 'candidate_id'), $this->sortedCandidateIds($first['occurrences']));
        $this->assertSame([1, 2, 3], array_values(array_unique(array_column($first['occurrences'], 'ayah_number'))));
        $this->assertSame('pending_review', $first['occurrences'][0]['review_status']);
    }

    public function test_in_pilot_verse_without_eligible_matches_is_distinct_from_outside_pilot(): void
    {
        $pilotPath = $this->temporaryFile('pilot-no-eligible-matches.json');
        $pilot = json_decode(file_get_contents(base_path('../reports/pilot-tajweed-review.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($pilot['groups'] as &$group) {
            if ($group['surah_number'] !== 108) {
                continue;
            }
            foreach ($group['ayahs'] as &$ayah) {
                if ($ayah['ayah_number'] === 1) {
                    foreach ($ayah['candidates'] as &$candidate) {
                        $candidate['reviewer_decision'] = null;
                    }
                    unset($candidate);
                }
            }
            unset($ayah);
        }
        unset($group);
        $pilotBytes = json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        file_put_contents($pilotPath, $pilotBytes);
        $snapshot = new KnowledgeSnapshot(['pilot' => $pilotPath], ['pilot' => hash('sha256', $pilotBytes)]);

        $result = (new DeterministicRetrievalService($snapshot))->byVerse(108, 1);

        $this->assertSame('no_reviewed_occurrence', $result['status']);
        $this->assertSame('in_pilot', $result['reference_scope']);
        $this->assertSame('available', $result['knowledge_availability']['status']);
        $this->assertSame('no_matches', $result['retrieval_status']);
        $this->assertSame(0, $result['match_count']);
        $this->assertSame([], $result['occurrences']);
        $this->assertStringContainsString('not evidence', $result['interpretation']);
    }

    public function test_candidate_id_is_opaque_and_returns_exact_stable_evidence(): void
    {
        $result = (new DeterministicRetrievalService(new KnowledgeSnapshot))->candidate('112:4:idgham-bila-ghunnah-noon.1:11:idgham');
        $occurrence = $result['occurrences'][0];

        $this->assertSame('found', $result['status']);
        $this->assertSame('112:4:idgham-bila-ghunnah-noon.1:11:idgham', $occurrence['candidate_id']);
        $this->assertSame('ن لَّ', $occurrence['target_text']);
        $this->assertSame('stable', $occurrence['rule']['status']);
        $this->assertSame('not_evaluated', $occurrence['contextual_applicability']);
        $this->assertSame('suitable', $occurrence['reviewer_decision']);
        $this->assertSame('pending_review', $occurrence['review_status']);
    }

    public function test_known_unsuitable_candidate_is_explicitly_excluded(): void
    {
        $result = (new DeterministicRetrievalService(new KnowledgeSnapshot))->candidate('112:4:madd-tabee-kalimi.2:22:3');

        $this->assertSame('excluded', $result['status']);
        $this->assertSame(['reviewer_unsuitable'], $result['exclusion_reasons']);
        $this->assertSame('unsuitable', $result['occurrence']['reviewer_decision']);
        $this->assertFalse($result['occurrence']['potentially_eligible']);
    }

    public function test_rule_lookup_is_exact_ordered_and_distinguishes_missing_coverage(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $found = $service->byRule('madd-tabee-kalimi.1', 111, 3);
        $noOccurrence = $service->byRule('tafkheem-rank-1-jazari.1');
        $unknown = $service->byRule('invented-rule.1');

        $this->assertSame('found', $found['status']);
        $this->assertNotEmpty($found['occurrences']);
        $this->assertSame('no_reviewed_occurrence', $noOccurrence['status']);
        $this->assertSame('pilot_limited', $noOccurrence['coverage']['status']);
        $this->assertSame('unknown_rule', $unknown['status']);
    }

    public function test_nonstable_rule_is_not_returned_as_evidence(): void
    {
        $result = (new DeterministicRetrievalService(new KnowledgeSnapshot))->byRule('tafkheem-rank-1-tahhan.3');

        $this->assertSame('excluded', $result['status']);
        $this->assertSame('disabled', $result['rule']['status']);
        $this->assertSame('rule_status_not_stable', $result['exclusion_reason']);
    }

    public function test_word_selector_keeps_multiple_rules_for_one_word_without_collapsing_them(): void
    {
        $result = (new DeterministicRetrievalService(new KnowledgeSnapshot))->byWord(114, 1, 'ٱلنَّاسِ');

        $this->assertSame('found', $result['status']);
        $this->assertCount(2, $result['occurrences']);
        $this->assertCount(1, $result['word_matches']);
        $this->assertSame(['noon-mushaddadah.1', 'madd-tabee-kalimi.1'], array_column(array_column($result['occurrences'], 'rule'), 'id'));
    }

    public function test_repeated_word_positions_are_reported_as_ambiguous_in_an_isolated_fixture(): void
    {
        $quranPath = $this->temporaryFile('quran-fixture.txt');
        $pilotPath = $this->temporaryFile('pilot-fixture.json');
        $quran = file_get_contents(base_path('storage/app/ai-knowledge/quran-uthmani.txt'));
        $quran = preg_replace_callback('/^114\|1\|(.*)$/mu', static fn (array $match): string => '114|1|'.$match[1].' ٱلنَّاسِ', $quran, 1);
        file_put_contents($quranPath, $quran);
        $pilot = json_decode(file_get_contents(base_path('../reports/pilot-tajweed-review.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($pilot['groups'] as &$group) {
            if ($group['surah_number'] !== 114) {
                continue;
            }
            foreach ($group['ayahs'] as &$ayah) {
                if ($ayah['ayah_number'] === 1) {
                    $ayah['text_uthmani'] .= ' ٱلنَّاسِ';
                    foreach ($ayah['candidates'] as &$candidate) {
                        $candidate['context_text'] = $ayah['text_uthmani'];
                    }
                    unset($candidate);
                }
            }
            unset($ayah);
        }
        unset($group);
        $pilot['source']['sha256'] = hash_file('sha256', $quranPath);
        file_put_contents($pilotPath, json_encode($pilot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $snapshot = new KnowledgeSnapshot(
            ['quran' => $quranPath, 'pilot' => $pilotPath],
            ['quran' => hash_file('sha256', $quranPath), 'pilot' => hash_file('sha256', $pilotPath)],
        );
        $result = (new DeterministicRetrievalService($snapshot))->byWord(114, 1, 'ٱلنَّاسِ');

        $this->assertSame('ambiguous', $result['status']);
        $this->assertCount(2, $result['word_matches']);
        $this->assertCount(2, $result['occurrences']);
        $this->assertNotSame($result['word_matches'][0], $result['word_matches'][1]);
    }

    public function test_target_and_span_selectors_use_exact_code_point_slices(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $target = $service->byTarget(112, 4, 'ن لَّ');
        $span = $service->bySpan(112, 4, 11, 16);

        $this->assertSame('found', $target['status']);
        $this->assertSame('found', $span['status']);
        $this->assertSame('ن لَّ', $span['occurrences'][0]['target_text']);
        $this->assertSame(11, $span['occurrences'][0]['span']['start_code_point']);
        $this->assertSame(16, $span['occurrences'][0]['span']['end_code_point']);
    }

    public function test_out_of_pilot_tajweed_query_returns_exact_verse_and_distinct_coverage(): void
    {
        $result = (new DeterministicRetrievalService(new KnowledgeSnapshot))->byWord(2, 2, 'ذَٰلِكَ');

        $this->assertSame('outside_pilot', $result['status']);
        $this->assertSame('outside_pilot', $result['coverage']['status']);
        $this->assertStringContainsString('ذَٰلِكَ', $result['verse']['text_uthmani']);
    }

    public function test_outside_pilot_and_invalid_reference_have_distinct_scope_and_retrieval_states(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $outside = $service->byVerse(2, 2);
        $invalid = $service->byVerse(115, 1);

        $this->assertSame('outside_pilot', $outside['status']);
        $this->assertSame('outside_pilot', $outside['reference_scope']);
        $this->assertSame('available', $outside['knowledge_availability']['status']);
        $this->assertSame('outside_pilot', $outside['retrieval_status']);
        $this->assertSame(0, $outside['match_count']);
        $this->assertSame('invalid_reference', $invalid['status']);
        $this->assertSame('invalid', $invalid['reference_scope']);
        $this->assertSame('invalid_reference', $invalid['retrieval_status']);
    }

    public function test_verse_range_and_occurrence_range_enforce_twenty_verse_limit(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $twenty = $service->byVerseRange(2, 1, 20);
        $tooMany = $service->byVerseRange(2, 1, 21);
        $reversed = $service->byVerseRange(2, 2, 1);

        $this->assertSame('outside_pilot', $twenty['retrieval_status']);
        $this->assertCount(20, $twenty['verses']);
        $this->assertSame('invalid_request', $tooMany['retrieval_status']);
        $this->assertSame('invalid_request', $reversed['retrieval_status']);
    }

    public function test_invalid_references_and_range_requests_are_rejected(): void
    {
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);

        $this->assertSame('invalid_reference', $service->verse(115, 1)['status']);
        $this->assertSame('invalid_request', $service->verseRange(2, 1, 21)['status']);
        $this->assertSame('invalid_request', $service->bySpan(112, 4, 4, 4)['status']);
        $this->assertSame('invalid_request', $service->byRule('madd-tabee-kalimi.1', 112, null)['status']);
    }

    public function test_corrupt_pilot_blocks_occurrence_retrieval_but_keeps_independent_quran_lookup(): void
    {
        $snapshot = new KnowledgeSnapshot([], ['pilot' => str_repeat('0', 64)]);
        $service = new DeterministicRetrievalService($snapshot);

        $this->assertSame('knowledge_unavailable', $service->candidate('112:4:idgham-bila-ghunnah-noon.1:11:idgham')['status']);
        $verse = $service->verse(2, 2);
        $occurrences = $service->byVerse(108, 1);
        $this->assertSame('found', $verse['status']);
        $this->assertSame('outside_pilot', $verse['reference_scope']);
        $this->assertSame('unavailable', $verse['knowledge_availability']['status']);
        $this->assertSame('in_pilot', $occurrences['reference_scope']);
        $this->assertSame('knowledge_unavailable', $occurrences['retrieval_status']);
        $this->assertSame(0, $occurrences['match_count']);
        $this->assertSame([], $occurrences['occurrences']);
        $this->assertSame((new KnowledgeSnapshot)->findVerse(108, 1)['text_uthmani'], $occurrences['verses'][0]['text_uthmani']);
    }

    public function test_corrupt_catalog_and_missing_pilot_are_reported_without_blocking_quran_text(): void
    {
        $catalogSnapshot = new KnowledgeSnapshot([], ['catalog' => str_repeat('0', 64)]);
        $catalogService = new DeterministicRetrievalService($catalogSnapshot);
        $missingPilotPath = $this->temporaryFile('missing-pilot.json');
        unlink($missingPilotPath);
        $missingPilotSnapshot = new KnowledgeSnapshot(['pilot' => $missingPilotPath]);
        $missingPilotService = new DeterministicRetrievalService($missingPilotSnapshot);

        $this->assertSame('found', $catalogService->verse(108, 1)['status']);
        $this->assertSame('knowledge_unavailable', $catalogService->byVerseRange(108, 1, 2)['retrieval_status']);
        $this->assertSame('found', $missingPilotService->verse(108, 1)['status']);
        $missing = $missingPilotService->byVerse(108, 1);
        $this->assertSame('knowledge_unavailable', $missing['retrieval_status']);
        $this->assertSame('in_pilot', $missing['reference_scope']);
    }

    public function test_invalid_quran_source_blocks_text_and_occurrence_retrieval(): void
    {
        $snapshot = new KnowledgeSnapshot([], ['quran' => str_repeat('0', 64)]);
        $service = new DeterministicRetrievalService($snapshot);
        $verse = $service->verse(108, 1);
        $occurrences = $service->byVerseRange(108, 1, 2);

        $this->assertSame('knowledge_unavailable', $verse['retrieval_status']);
        $this->assertSame('unknown', $verse['reference_scope']);
        $this->assertSame('knowledge_unavailable', $occurrences['retrieval_status']);
        $this->assertSame('unavailable', $occurrences['knowledge_availability']['status']);
        $this->assertSame([], $occurrences['verses']);
    }

    public function test_snapshot_identity_is_stable_until_explicit_refresh_and_refresh_revalidates_files(): void
    {
        $temporaryPilot = tempnam(sys_get_temp_dir(), 'tajweed-pilot-');
        $this->assertNotFalse($temporaryPilot);
        $this->temporaryFiles[] = $temporaryPilot;
        $pilotBytes = file_get_contents(base_path('../reports/pilot-tajweed-review.json'));
        file_put_contents($temporaryPilot, $pilotBytes);
        $snapshot = new KnowledgeSnapshot(['pilot' => $temporaryPilot], ['pilot' => hash('sha256', $pilotBytes)]);
        $firstIdentity = $snapshot->retrievalData()['identity'];

        file_put_contents($temporaryPilot, '{"changed":true}');
        $this->assertSame($firstIdentity, $snapshot->retrievalData()['identity']);
        $this->assertFalse($snapshot->refresh()['valid']);
        $this->assertNull($snapshot->retrievalData());
    }

    public function test_retrieval_does_not_query_the_database(): void
    {
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        $service = new DeterministicRetrievalService(new KnowledgeSnapshot);
        $service->verse(108, 1);
        $service->byRule('madd-munfasil.1');
        $service->byWord(114, 1, 'ٱلنَّاسِ');

        $this->assertSame(0, $queries);
    }

    private function temporaryFile(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tajweed-'.$prefix.'-');
        $this->assertNotFalse($path);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function sortedCandidateIds(array $occurrences): array
    {
        $sorted = $occurrences;
        usort($sorted, static fn (array $left, array $right): int => [$left['surah_number'], $left['ayah_number'], $left['span']['start_code_point'], $left['span']['end_code_point'], $left['candidate_id']] <=> [$right['surah_number'], $right['ayah_number'], $right['span']['start_code_point'], $right['span']['end_code_point'], $right['candidate_id']]);

        return array_column($sorted, 'candidate_id');
    }
}
