<?php

namespace Tests\Unit\AiKnowledge;

use App\Services\AiKnowledge\DeterministicContextResolver;
use App\Services\AiKnowledge\DeterministicRetrievalService;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use App\Services\AiKnowledge\SemanticSidecarValidator;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeterministicContextResolverTest extends TestCase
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

    public function test_all_118_candidates_are_evaluated_once_and_the_single_exclusion_stays_excluded(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);
        $allResults = [];
        foreach ([108 => 3, 109 => 6, 110 => 3, 111 => 5, 112 => 4, 113 => 5, 114 => 6] as $surah => $lastAyah) {
            $allResults = array_merge($allResults, $resolver->resolveVerseRange($surah, 1, $lastAyah)['results']);
        }
        $excluded = $resolver->resolveCandidate('112:4:madd-tabee-kalimi.2:22:3');
        $ids = array_column($allResults, 'candidate_id');
        $ids[] = $excluded['candidate_id'];

        $this->assertCount(117, $allResults);
        $this->assertCount(118, array_unique($ids));
        $this->assertSame('excluded', $excluded['resolution_status']);
        $this->assertSame(12, count(array_filter($allResults, static fn (array $item): bool => ($item['reason'] ?? null) === 'approved_contextual_semantics_are_verbatim_only')));
        $this->assertSame([
            'applicable' => 55,
            'context_required' => 50,
            'unresolved' => 12,
        ], array_count_values(array_column($allResults, 'resolution_status')));
    }

    public function test_munfasil_returns_correct_wasl_waqf_and_unknown_results(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);
        $id = '108:1:madd-munfasil.1:40';

        $wasl = $resolver->resolveCandidate($id, $this->boundaryContext($snapshot, $id, 'wasl'));
        $waqf = $resolver->resolveCandidate($id, $this->stopContext($snapshot, $id, 'pure_sukoon'));
        $unknown = $resolver->resolveCandidate($id);

        $this->assertSame('applicable', $wasl['resolution_status']);
        $this->assertSame([4, 5], $wasl['selected_outcome']['harakat']);
        $this->assertSame('approved_alternative', $waqf['resolution_status']);
        $this->assertSame([2], $waqf['selected_outcome']['harakat']);
        $this->assertSame('not_applicable', $waqf['original_rule']['applicability']);
        $this->assertSame('context_required', $unknown['resolution_status']);
        $this->assertCount(2, $unknown['conditional_outcomes']);
    }

    public function test_muttasil_arid_silah_and_madd_iwad_keep_their_distinct_contexts(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);

        $muttasilId = '110:1:madd-muttasil.1:48:1';
        $muttasilWasl = $resolver->resolveCandidate($muttasilId, $this->boundaryContext($snapshot, $muttasilId, 'wasl'));
        $muttasilStop = $resolver->resolveCandidate($muttasilId, $this->stopContext($snapshot, $muttasilId, 'pure_sukoon'));
        $this->assertSame([4, 5], $muttasilWasl['selected_outcome']['harakat']);
        $this->assertSame([4, 5, 6], $muttasilStop['selected_outcome']['harakat']);

        $aridId = '111:3:madd-tabee-kalimi.1:13:5';
        $aridStop = $resolver->resolveCandidate($aridId, $this->stopContext($snapshot, $aridId, 'pure_sukoon'));
        $this->assertSame('approved_alternative', $aridStop['resolution_status']);
        $this->assertSame('madd_arid_lissukoon', $aridStop['selected_outcome']['result']);
        $this->assertSame([2, 4, 6], $aridStop['selected_outcome']['harakat']);
        $this->assertNull($aridStop['selected_outcome']['catalog_rule_id']);

        $silahId = '112:4:madd-silah-sughra.1:16:2';
        $silahStop = $resolver->resolveCandidate($silahId, $this->stopContext($snapshot, $silahId, 'pure_sukoon'));
        $this->assertSame('not_applicable', $silahStop['resolution_status']);
        $this->assertSame('no_silah', $silahStop['selected_outcome']['result']);

        $ikhfaId = '111:3:ikhfa-haqiqi-tanween.1:14:4';
        $ikhfaStop = $resolver->resolveCandidate($ikhfaId, $this->stopContext($snapshot, $ikhfaId, 'pure_sukoon'));
        $this->assertSame('not_applicable', $ikhfaStop['resolution_status']);
        $this->assertSame('madd_iwad', $ikhfaStop['separate_contextual_effects'][0]['result']);
        $this->assertSame('separate_effect_not_replacement_of_original_candidate', $ikhfaStop['separate_contextual_effects'][0]['relationship']);
    }

    public function test_ikhfa_and_izhar_shafawi_require_their_exact_word_boundary(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);

        foreach ([
            '113:2:ikhfa-haqiqi-noon.1:2:ikhfa',
            '112:3:izhar-shafawi-meem.1:16:2',
        ] as $id) {
            $wasl = $resolver->resolveCandidate($id, $this->boundaryContext($snapshot, $id, 'wasl'));
            $waqf = $resolver->resolveCandidate($id, $this->boundaryContext($snapshot, $id, 'waqf'));
            $this->assertSame('applicable', $wasl['resolution_status']);
            $this->assertSame('not_applicable', $waqf['resolution_status']);
            $this->assertSame('no_cross_word_occurrence', $waqf['selected_outcome']['result']);
        }
    }

    public function test_context_independent_ghunnah_and_qalqalah_remain_applicable(): void
    {
        $resolver = $this->resolver(new KnowledgeSnapshot);
        $ghunnah = $resolver->resolveCandidate('114:6:noon-mushaddadah.1:20');
        $qalqalah = $resolver->resolveCandidate('111:5:qalqalah-sughra.1:15:extra');

        $this->assertSame('applicable', $ghunnah['resolution_status']);
        $this->assertSame([2], $ghunnah['selected_outcome']['harakat']);
        $this->assertSame('applicable', $qalqalah['resolution_status']);
        $this->assertSame('qalqalah-sughra.1', $qalqalah['selected_outcome']['catalog_rule_id']);
    }

    public function test_no_wasl_is_inferred_at_an_ayah_boundary(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);
        $id = '114:6:madd-tabee-kalimi.1:23';

        $unknown = $resolver->resolveCandidate($id);
        $waqf = $resolver->resolveCandidate($id, $this->stopContext($snapshot, $id, 'pure_sukoon'));

        $this->assertSame('context_required', $unknown['resolution_status']);
        $this->assertSame('approved_alternative', $waqf['resolution_status']);
        $this->assertSame('madd_arid_lissukoon', $waqf['selected_outcome']['result']);

        $crossId = '109:2:madd-tabee-kalimi.2:26:3';
        $record = $this->readSidecar()['records'][$crossId];
        $leftVerse = $snapshot->findVerse(109, 2)['text_uthmani'];
        $rightVerse = $snapshot->findVerse(109, 3)['text_uthmani'];
        $leftWords = $this->wordSpans($leftVerse);
        $rightWords = $this->wordSpans($rightVerse);
        $crossAyah = $resolver->resolveCandidate($crossId, ['cross_ayah_boundaries' => [[
            'left_surah_number' => 109,
            'left_ayah_number' => 2,
            'left_word_span' => $record['text_anchors']['word_span'],
            'right_surah_number' => 109,
            'right_ayah_number' => 3,
            'right_word_span' => $rightWords[0]['span'],
            'mode' => 'wasl',
        ]]]);
        $this->assertSame('applicable', $crossAyah['resolution_status']);
        $this->assertSame([2], $crossAyah['selected_outcome']['harakat']);
        $this->assertSame($leftWords[array_key_last($leftWords)]['span'], $record['text_anchors']['word_span']);
    }

    public function test_twelve_verbatim_only_records_are_unresolved_even_when_context_is_supplied(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);
        $results = [];
        foreach ([108 => 3, 109 => 6, 110 => 3, 111 => 5, 112 => 4, 113 => 5, 114 => 6] as $surah => $lastAyah) {
            $results = array_merge($results, $resolver->resolveVerseRange($surah, 1, $lastAyah)['results']);
        }
        $unresolved = array_values(array_filter($results, static fn (array $item): bool => ($item['reason'] ?? null) === 'approved_contextual_semantics_are_verbatim_only'));
        $ids = array_column($unresolved, 'candidate_id');

        $this->assertCount(12, $unresolved);
        $this->assertContains('113:1:tafkheem-rank-5-relative-jazari.1:68:4', $ids);
        $this->assertContains('109:6:izhar-shafawi-meem.1:4:1', $ids);
        foreach ($unresolved as $result) {
            $this->assertSame('unresolved', $result['resolution_status']);
        }
    }

    public function test_unsupported_profile_and_waqf_mode_return_unresolved(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $resolver = $this->resolver($snapshot);
        $id = '108:1:madd-munfasil.1:40';

        $profile = $resolver->resolveCandidate($id, ['profile' => ['riwayah' => 'other', 'tariq' => 'other']]);
        $waqfMode = $resolver->resolveCandidate($id, ['stops' => [[
            'surah_number' => 108,
            'ayah_number' => 1,
            'word_span' => [40, 47],
            'mode' => 'other_waqf',
        ]]]);

        $this->assertSame('unresolved', $profile['resolution_status']);
        $this->assertSame('reading_profile_not_supported', $profile['reason']);
        $this->assertSame('unresolved', $waqfMode['resolution_status']);
        $this->assertSame('waqf_mode_not_approved_for_resolution', $waqfMode['reason']);
    }

    public function test_missing_sidecar_fails_closed_while_exact_quran_lookup_remains_available(): void
    {
        $snapshot = new KnowledgeSnapshot;
        $missing = tempnam(sys_get_temp_dir(), 'tajweed-sidecar-missing-');
        unlink($missing);
        $this->temporaryFiles[] = $missing;
        $resolver = $this->resolver($snapshot, ['sidecar' => $missing]);

        $this->assertSame('knowledge_unavailable', $resolver->resolveCandidate('108:1:madd-munfasil.1:40')['resolution_status']);
        $this->assertSame('found', (new DeterministicRetrievalService($snapshot))->verse(108, 1)['status']);
    }

    public function test_resolver_does_not_query_the_database(): void
    {
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });

        $result = $this->resolver(new KnowledgeSnapshot)->resolveCandidate('108:1:madd-munfasil.1:40');

        $this->assertSame('context_required', $result['resolution_status']);
        $this->assertSame(0, $queries);
    }

    private function resolver(KnowledgeSnapshot $snapshot, array $validatorPaths = []): DeterministicContextResolver
    {
        return new DeterministicContextResolver(
            $snapshot,
            new DeterministicRetrievalService($snapshot),
            new SemanticSidecarValidator($validatorPaths),
        );
    }

    private function boundaryContext(KnowledgeSnapshot $snapshot, string $candidateId, string $mode): array
    {
        $record = $this->readSidecar()['records'][$candidateId];
        $anchor = $record['text_anchors'];
        $verse = $snapshot->findVerse($anchor['surah_number'], $anchor['ayah_number'])['text_uthmani'];
        $tokens = $this->wordSpans($verse);
        $rightSpan = null;
        foreach ($tokens as $index => $token) {
            if ($token['span'] === $anchor['word_span']) {
                $rightSpan = $tokens[$index + 1]['span'] ?? null;
                break;
            }
        }

        return ['word_boundaries' => [[
            'surah_number' => $anchor['surah_number'],
            'ayah_number' => $anchor['ayah_number'],
            'left_word_span' => $anchor['word_span'],
            'right_word_span' => $rightSpan,
            'mode' => $mode,
        ]]];
    }

    private function stopContext(KnowledgeSnapshot $snapshot, string $candidateId, string $mode): array
    {
        $anchor = $this->readSidecar()['records'][$candidateId]['text_anchors'];

        return ['stops' => [[
            'surah_number' => $anchor['surah_number'],
            'ayah_number' => $anchor['ayah_number'],
            'word_span' => $anchor['word_span'],
            'mode' => $mode,
        ]]];
    }

    private function wordSpans(string $text): array
    {
        preg_match_all('/\S+/u', $text, $matches, PREG_OFFSET_CAPTURE);
        $result = [];
        foreach ($matches[0] as [$word, $byteOffset]) {
            $start = mb_strlen(substr($text, 0, $byteOffset), 'UTF-8');
            $result[] = ['text' => $word, 'span' => [$start, $start + mb_strlen($word, 'UTF-8')]];
        }

        return $result;
    }

    private function readSidecar(): array
    {
        return json_decode(
            file_get_contents(base_path('storage/app/ai-knowledge/tajweed-semantic-sidecar-v1.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }
}
