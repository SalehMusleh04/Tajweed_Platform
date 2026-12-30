<?php

namespace Tests\Unit\AiKnowledge;

use App\Services\AiKnowledge\DeterministicTajweedRuleEngine;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use Tests\TestCase;

class DeterministicTajweedRuleEngineTest extends TestCase
{
    public function test_engine_finds_an_exact_full_quran_candidate_inside_pilot_without_claiming_manual_review(): void
    {
        $engine = app(DeterministicTajweedRuleEngine::class);
        $result = $engine->applyToVerse(114, 4);
        $candidate = $this->candidate($result['results'], 'ikhfa-haqiqi-noon.1');
        $verse = app(KnowledgeSnapshot::class)->findVerse(114, 4);

        $this->assertSame('in_pilot', $result['reference_scope']);
        $this->assertNotNull($candidate);
        $this->assertSame('ن شَ', $candidate['target_text']);
        $this->assertSame('not_manually_reviewed', $candidate['review_status']);
        $this->assertSame(
            mb_substr($verse['text_uthmani'], $candidate['span']['start_code_point'], $candidate['span']['end_code_point'] - $candidate['span']['start_code_point'], 'UTF-8'),
            $candidate['target_text'],
        );
    }

    public function test_engine_finds_madd_munfasil_outside_pilot_and_requires_wasl_context(): void
    {
        $result = app(DeterministicTajweedRuleEngine::class)->applyToVerse(2, 4);
        $candidate = $this->candidate($result['results'], 'madd-munfasil.1');

        $this->assertSame('outside_pilot', $result['reference_scope']);
        $this->assertNotNull($candidate);
        $this->assertSame('context_required', $candidate['context_status']);
        $this->assertSame('computed_candidate', $candidate['status']);
        $this->assertStringContainsString('مَآ أُ', $candidate['target_text']);
    }

    public function test_whole_quran_search_is_bounded_and_labels_every_match_as_computed(): void
    {
        $result = app(DeterministicTajweedRuleEngine::class)->searchRule('ikhfa-haqiqi-noon.1', limit: 25);

        $this->assertSame('complete_for_rule_pattern', $result['status']);
        $this->assertSame(25, $result['match_count']);
        $this->assertTrue($result['truncated']);
        $this->assertContains(2, array_column($result['results'], 'surah_number'));
        $this->assertSame(['not_manually_reviewed'], array_values(array_unique(array_column($result['results'], 'review_status'))));
    }

    public function test_approved_jazari_tafkheem_is_separate_from_the_alternate_tahhan_classification(): void
    {
        $result = app(DeterministicTajweedRuleEngine::class)->applyToVerse(114, 4);
        $ids = array_column($result['results'], 'rule_id');
        $coverage = app(DeterministicTajweedRuleEngine::class)->coverageMatrix();
        $tahhan = collect($coverage['rules'])->firstWhere('rule_id', 'tafkheem-rank-1-tahhan.1');

        $this->assertContains('tafkheem-rank-2-jazari.1', $ids);
        $this->assertNotContains('tafkheem-rank-1-tahhan.1', $ids);
        $this->assertSame('unresolved', $tahhan['engine_status']);
        $this->assertSame('alternate_tafkheem_classification_not_selected_for_engine', $tahhan['reason']);
    }

    public function test_engine_applies_representative_stable_patterns_across_rule_families(): void
    {
        $engine = app(DeterministicTajweedRuleEngine::class);
        $families = [
            'noon_sakinah_tanween' => 'ikhfa-haqiqi-noon.1',
            'meem_sakinah' => 'idgham-shafawi-meem.1',
            'ghunnah' => 'noon-mushaddadah.1',
            'madd' => 'madd-badal.1',
            'tafkhim_tarqeeq' => 'raa-tafkheem.1',
        ];

        foreach ($families as $family => $ruleId) {
            $result = $engine->searchRule($ruleId, limit: 1);

            $this->assertSame('complete_for_rule_pattern', $result['status'], $family);
            $this->assertCount(1, $result['results'], $family);
            $this->assertSame('not_manually_reviewed', $result['results'][0]['review_status'], $family);
        }
    }

    public function test_rules_marked_for_review_remain_unresolved(): void
    {
        $coverage = app(DeterministicTajweedRuleEngine::class)->coverageMatrix();
        $qalqalah = collect($coverage['rules'])->firstWhere('rule_id', 'qalqalah-sughra.1');

        $this->assertSame('unresolved', $qalqalah['engine_status']);
        $this->assertSame('catalog_marks_condition_needs_review', $qalqalah['reason']);
    }

    public function test_iqlab_matches_the_tanzil_small_meem_sign_without_rewriting_quran_text(): void
    {
        $engine = app(DeterministicTajweedRuleEngine::class);
        $result = $engine->applyToVerse(2, 27);
        $candidate = $this->candidate($result['results'], 'iqlab-noon.1');
        $verse = app(KnowledgeSnapshot::class)->findVerse(2, 27);

        $this->assertNotNull($candidate);
        $this->assertSame('not_manually_reviewed', $candidate['review_status']);
        $this->assertStringContainsString("\u{06E2}", $candidate['target_text']);
        $this->assertSame(
            mb_substr($verse['text_uthmani'], $candidate['span']['start_code_point'], $candidate['span']['end_code_point'] - $candidate['span']['start_code_point'], 'UTF-8'),
            $candidate['target_text'],
        );
    }

    public function test_unsuitable_pilot_madd_candidate_is_not_reintroduced_by_an_overlapping_rule(): void
    {
        $result = app(DeterministicTajweedRuleEngine::class)->applyToVerse(112, 4);

        $this->assertGreaterThan(0, $result['suppressed_by_pilot_exclusion_count']);
        $this->assertNotContains('madd-munfasil.3', array_column($result['results'], 'rule_id'));
        $this->assertNotContains('madd-tabee-kalimi.2', array_column($result['results'], 'rule_id'));
        $this->assertContains('izhar-halqi-tanween.1', array_column($result['results'], 'rule_id'));
    }

    public function test_dagger_alif_and_fathatan_alif_carriers_match_the_catalog_without_changing_offsets(): void
    {
        $snapshot = app(KnowledgeSnapshot::class);
        $engine = app(DeterministicTajweedRuleEngine::class);
        $data = $snapshot->retrievalData();
        $daggerCandidates = array_values(array_filter(
            $data['candidates'],
            static fn (array $candidate): bool => $candidate['rule_id'] === 'madd-tabee-kalimi.1'
                && str_contains($candidate['target_text'], "\u{0670}"),
        ));

        $this->assertNotEmpty($daggerCandidates);
        foreach ($daggerCandidates as $candidate) {
            $result = $engine->applyToVerse($candidate['surah_number'], $candidate['ayah_number']);
            $overlap = array_filter($result['results'], static fn (array $computed): bool =>
                $computed['rule_id'] === $candidate['rule_id']
                && $computed['span']['start_code_point'] < $candidate['span']['end_code_point']
                && $computed['span']['end_code_point'] > $candidate['span']['start_code_point']);

            $this->assertNotEmpty($overlap, $candidate['candidate_id']);
        }

        foreach ([[111, 3, 'ikhfa-haqiqi-tanween.1'], [112, 4, 'izhar-halqi-tanween.1']] as [$surah, $ayah, $ruleId]) {
            $result = $engine->applyToVerse($surah, $ayah);
            $this->assertNotNull($this->candidate($result['results'], $ruleId), "Expected the terminal fatḥ tanween carrier to resolve in {$surah}:{$ayah}.");
        }
    }

    public function test_non_shaddad_noon_does_not_match_the_mushaddadah_rule(): void
    {
        $result = app(DeterministicTajweedRuleEngine::class)->applyToVerse(113, 2);

        $this->assertNotContains('noon-mushaddadah.1', array_column($result['results'], 'rule_id'));
        $this->assertNotNull($this->candidate($result['results'], 'ikhfa-haqiqi-noon.1'));
    }

    public function test_wasl_hamzah_is_not_treated_as_a_qata_hamzah_for_munfasil(): void
    {
        $result = app(DeterministicTajweedRuleEngine::class)->applyToVerse(2, 29);
        $verse = app(KnowledgeSnapshot::class)->findVerse(2, 29);
        $waslBoundary = mb_strpos($verse['text_uthmani'], "\u{0641}\u{0650}\u{0649} \u{0671}\u{0644}", 0, 'UTF-8');

        $this->assertNotFalse($waslBoundary);
        foreach ($result['results'] as $candidate) {
            if (! str_starts_with($candidate['rule_id'], 'madd-munfasil.')) {
                continue;
            }
            $this->assertFalse(
                $candidate['span']['start_code_point'] <= $waslBoundary
                    && $candidate['span']['end_code_point'] > $waslBoundary,
                'A hamzat-wasl boundary must not be emitted as madd munfasil.',
            );
        }
    }

    public function test_all_pilot_candidates_compare_without_partial_span_crossings(): void
    {
        $snapshot = app(KnowledgeSnapshot::class);
        $engine = app(DeterministicTajweedRuleEngine::class);
        $data = $snapshot->retrievalData();
        $coverage = collect($engine->coverageMatrix()['rules'])->keyBy('rule_id');
        $resultsByVerse = [];
        foreach ($data['candidates'] as $candidate) {
            $key = $candidate['surah_number'].':'.$candidate['ayah_number'];
            $resultsByVerse[$key] ??= $engine->applyToVerse($candidate['surah_number'], $candidate['ayah_number'])['results'];
        }

        $counts = ['exact' => 0, 'contained' => 0, 'partial_crossing' => 0, 'no_match' => 0];
        $unresolvedOrExcluded = 0;
        foreach ($data['candidates'] as $candidate) {
            $key = $candidate['surah_number'].':'.$candidate['ayah_number'];
            $sameRule = array_values(array_filter(
                $resultsByVerse[$key],
                static fn (array $result): bool => $result['rule_id'] === $candidate['rule_id'],
            ));
            $start = $candidate['span']['start_code_point'];
            $end = $candidate['span']['end_code_point'];
            $exact = array_filter($sameRule, static fn (array $result): bool =>
                $result['span']['start_code_point'] === $start && $result['span']['end_code_point'] === $end);
            $overlaps = array_filter($sameRule, static fn (array $result): bool =>
                $result['span']['start_code_point'] < $end && $result['span']['end_code_point'] > $start);

            if ($exact !== []) {
                $counts['exact']++;
            } elseif ($overlaps !== []) {
                $contained = array_filter($overlaps, static fn (array $result): bool =>
                    $result['span']['start_code_point'] <= $start && $result['span']['end_code_point'] >= $end);
                $counts[$contained !== [] ? 'contained' : 'partial_crossing']++;
            } else {
                $counts['no_match']++;
                if (($candidate['reviewer_decision'] ?? null) === 'unsuitable'
                    || ($coverage->get($candidate['rule_id'])['engine_status'] ?? null) === 'unresolved') {
                    $unresolvedOrExcluded++;
                }
            }
        }

        $this->assertSame(['exact' => 58, 'contained' => 52, 'partial_crossing' => 0, 'no_match' => 8], $counts);
        $this->assertSame(8, $unresolvedOrExcluded);
    }

    private function candidate(array $results, string $ruleId): ?array
    {
        foreach ($results as $result) {
            if (($result['rule_id'] ?? null) === $ruleId) {
                return $result;
            }
        }

        return null;
    }
}
