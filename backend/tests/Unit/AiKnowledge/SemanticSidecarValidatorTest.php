<?php

namespace Tests\Unit\AiKnowledge;

use App\Services\AiKnowledge\KnowledgeSnapshot;
use App\Services\AiKnowledge\SemanticSidecarValidator;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SemanticSidecarValidatorTest extends TestCase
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

    public function test_complete_sidecar_matches_all_118_final_phase_3b_decisions_and_classes(): void
    {
        $result = (new SemanticSidecarValidator)->validate(new KnowledgeSnapshot);

        $this->assertTrue($result['valid'], json_encode($result['errors']));
        $this->assertSame(118, $result['record_count']);
        $this->assertSame([
            'different_outcomes_by_context' => 62,
            'context_independent_in_supported_profile' => 55,
            'excluded' => 1,
            'unresolved' => 0,
        ], $result['class_counts']);
        $sidecar = $this->readSidecar();
        $this->assertSame('different_outcomes_by_context', $sidecar['records']['108:1:madd-munfasil.1:40']['semantic_class']);
        $this->assertSame([4, 5], $sidecar['records']['108:1:madd-munfasil.1:40']['approved_contextual_outcomes'][0]['harakat']);
        $this->assertSame('excluded', $sidecar['records']['112:4:madd-tabee-kalimi.2:22:3']['semantic_class']);
        $this->assertSame([], $sidecar['records']['112:4:madd-tabee-kalimi.2:22:3']['approved_contextual_outcomes']);
        $this->assertSame('madd-iwad.1', $sidecar['records']['111:3:ikhfa-haqiqi-tanween.1:14:4']['approved_contextual_outcomes'][1]['separate_contextual_effect']['catalog_rule_id']);
        $this->assertSame('separate_effect_not_replacement_of_original_candidate', $sidecar['records']['111:3:ikhfa-haqiqi-tanween.1:14:4']['approved_contextual_outcomes'][1]['separate_contextual_effect']['relationship']);
    }

    public function test_missing_and_unknown_candidate_ids_fail_closed(): void
    {
        $sidecar = $this->readSidecar();
        unset($sidecar['records']['108:1:madd-munfasil.1:40']);
        $sidecar['records']['unknown:opaque-id'] = ['candidate_id' => 'unknown:opaque-id'];
        $result = $this->validateFixture($sidecar);
        $codes = array_column($result['errors'], 'code');

        $this->assertFalse($result['valid']);
        $this->assertContains('missing_candidate_id', $codes);
        $this->assertContains('unknown_candidate_id', $codes);
    }

    public function test_madd_contexts_silah_independence_and_tafkheem_statement_are_preserved(): void
    {
        $sidecar = $this->readSidecar();
        $muttasil = $sidecar['records']['110:1:madd-muttasil.1:48:1']['approved_contextual_outcomes'];
        $this->assertSame([4, 5], $muttasil[0]['harakat']);
        $this->assertSame([4, 5, 6], $muttasil[1]['harakat']);

        $arid = $sidecar['records']['111:3:madd-tabee-kalimi.1:13:5']['approved_contextual_outcomes'];
        $this->assertSame('madd_tabee', $arid[0]['result']);
        $this->assertSame([2, 4, 6], $arid[1]['harakat']);
        $this->assertSame('not_applicable_as_natural_madd', $arid[1]['original_rule_applicability']);
        $this->assertNull($arid[1]['catalog_rule_id']);

        $silah = $sidecar['records']['112:4:madd-silah-sughra.1:16:2']['approved_contextual_outcomes'];
        $this->assertSame([2], $silah[0]['harakat']);
        $this->assertSame('no_silah', $silah[1]['result']);
        $this->assertSame('not_applicable', $silah[1]['original_rule_applicability']);

        $independent = $sidecar['records']['111:3:madd-tabee-kalimi.1:13:3'];
        $this->assertSame('context_independent_in_supported_profile', $independent['semantic_class']);
        $this->assertSame([2], $independent['approved_contextual_outcomes'][0]['harakat']);

        $contextualTafkheem = $sidecar['records']['113:1:tafkheem-rank-5-relative-jazari.1:68:4'];
        $this->assertSame('different_outcomes_by_context', $contextualTafkheem['semantic_class']);
        $this->assertSame('verbatim_owner_approved_contextual_outcome', $contextualTafkheem['approved_contextual_outcomes'][0]['result']);
        $this->assertSame($contextualTafkheem['decision_provenance']['source_statement_verbatim'], $contextualTafkheem['approved_contextual_outcomes'][0]['source_statement']);
        $this->assertSame('preserved_verbatim_for_no_resolver_in_phase3c', $contextualTafkheem['approved_contextual_outcomes'][0]['normalization_status']);
    }

    public function test_duplicate_json_record_keys_fail_closed(): void
    {
        $bytes = file_get_contents(base_path('storage/app/ai-knowledge/tajweed-semantic-sidecar-v1.json'));
        $position = strrpos($bytes, "\n    }\n}");
        $this->assertNotFalse($position);
        $duplicateId = json_encode('108:1:madd-munfasil.1:40', JSON_THROW_ON_ERROR);
        $bytes = substr($bytes, 0, $position).",\n        {$duplicateId}: {}".substr($bytes, $position);
        $result = $this->validateBytes($bytes);

        $this->assertFalse($result['valid']);
        $this->assertContains('duplicate_record_key', array_column($result['errors'], 'code'));
    }

    public function test_corrupt_json_and_source_hash_mismatch_fail_closed(): void
    {
        $corrupt = $this->validateBytes('{"records":');
        $this->assertContains('sidecar_invalid_json', array_column($corrupt['errors'], 'code'));

        $sidecar = $this->readSidecar();
        $sidecar['source_snapshot']['tanzil_sha256'] = str_repeat('0', 64);
        $hashMismatch = $this->validateFixture($sidecar);
        $this->assertContains('source_hash_mismatch', array_column($hashMismatch['errors'], 'code'));

        $sidecar = $this->readSidecar();
        $sidecar['source_snapshot']['snapshot_identity'] = str_repeat('f', 64);
        $identityMismatch = $this->validateFixture($sidecar);
        $this->assertContains('snapshot_identity_mismatch', array_column($identityMismatch['errors'], 'code'));

        $sidecar = $this->readSidecar();
        $sidecar['reading_profile']['tariq'] = 'unsupported-route';
        $profileMismatch = $this->validateFixture($sidecar);
        $this->assertContains('reading_profile_mismatch', array_column($profileMismatch['errors'], 'code'));
    }

    public function test_missing_sidecar_fails_closed(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tajweed-sidecar-missing-');
        unlink($path);
        $this->temporaryFiles[] = $path;
        $result = (new SemanticSidecarValidator(['sidecar' => $path]))->validate(new KnowledgeSnapshot);

        $this->assertFalse($result['valid']);
        $this->assertContains('sidecar_missing', array_column($result['errors'], 'code'));
    }

    public function test_invalid_target_span_and_wrong_word_anchor_fail_closed(): void
    {
        $sidecar = $this->readSidecar();
        $id = '108:1:madd-munfasil.1:40';
        $sidecar['records'][$id]['text_anchors']['target_span'] = [44, 46];
        $result = $this->validateFixture($sidecar);
        $codes = array_column($result['errors'], 'code');

        $this->assertContains('target_anchor_mismatch', $codes);

        $sidecar = $this->readSidecar();
        $sidecar['records'][$id]['text_anchors']['word_text'] = 'wrong';
        $result = $this->validateFixture($sidecar);
        $codes = array_column($result['errors'], 'code');
        $this->assertContains('word_anchor_mismatch', $codes);
    }

    public function test_unapproved_outcome_and_nonstable_outcome_rule_are_rejected(): void
    {
        $sidecar = $this->readSidecar();
        $id = '108:1:madd-munfasil.1:40';
        $sidecar['records'][$id]['approved_contextual_outcomes'][0]['approval_status'] = 'proposed';
        $sidecar['records'][$id]['approved_contextual_outcomes'][1]['catalog_rule_id'] = 'tafkheem-rank-1-tahhan.3';
        $result = $this->validateFixture($sidecar);
        $codes = array_column($result['errors'], 'code');

        $this->assertContains('unapproved_outcome', $codes);
        $this->assertContains('outcome_rule_ineligible', $codes);
    }

    public function test_validator_and_validation_command_do_not_query_the_database(): void
    {
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });

        $result = (new SemanticSidecarValidator)->validate(new KnowledgeSnapshot);

        $this->assertTrue($result['valid'], json_encode($result['errors']));
        $this->assertSame(0, $queries);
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

    private function validateFixture(array $sidecar): array
    {
        return $this->validateBytes(json_encode($sidecar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function validateBytes(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'tajweed-sidecar-');
        file_put_contents($path, $bytes);
        $this->temporaryFiles[] = $path;

        return (new SemanticSidecarValidator(['sidecar' => $path]))->validate(new KnowledgeSnapshot);
    }
}
