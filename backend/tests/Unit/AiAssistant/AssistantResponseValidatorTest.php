<?php

namespace Tests\Unit\AiAssistant;

use App\Services\AiAssistant\AssistantResponseValidator;
use App\Services\AiAssistant\ModelDraftValidator;
use App\Services\AiAssistant\Providers\MockLanguageModelProvider;
use Tests\TestCase;

class AssistantResponseValidatorTest extends TestCase
{
    public function test_exact_verse_claim_is_allowed_and_modified_text_is_rejected(): void
    {
        $evidence = ['items' => [['evidence_id' => 'quran:108:1', 'kind' => 'quran_verse', 'text_uthmani' => 'exact source text']]];
        $base = ['schema_version' => 'assistant-response-v1', 'status' => 'answered', 'locale' => 'en', 'answer' => 'exact source text', 'evidence_ids' => ['quran:108:1'], 'claims' => [['type' => 'verse_text', 'evidence_id' => 'quran:108:1', 'text' => 'exact source text']], 'limitations' => []];
        $validator = app(AssistantResponseValidator::class);
        $this->assertTrue($validator->validate($base, $evidence, 'en')['valid']);
        $base['claims'][0]['text'] = 'modified source text';
        $this->assertSame('quran_text_not_exact', $validator->validate($base, $evidence, 'en')['reason']);
    }

    public function test_model_draft_schema_rejects_unknown_evidence_and_extra_fields(): void
    {
        $validator = app(ModelDraftValidator::class);
        $evidence = ['items' => [['evidence_id' => 'quran:108:1']]];
        $provider = new MockLanguageModelProvider;
        $draft = $provider->draft(['locale' => 'en'], $evidence);
        $this->assertTrue($validator->validate($draft, $evidence, 'en')['valid']);
        $draft['segments'][0]['evidence_ids'] = ['outside:1'];
        $this->assertSame('unknown_evidence_id', $validator->validate($draft, $evidence, 'en')['reason']);
        $draft['unexpected'] = 'prompt injection';
        $this->assertSame('draft_schema_invalid', $validator->validate($draft, $evidence, 'en')['reason']);
    }

    public function test_response_validator_rejects_unknown_claims_and_unsettled_or_changed_harakat(): void
    {
        $validator = app(AssistantResponseValidator::class);
        $evidence = ['items' => [[
            'evidence_id' => 'pilot:candidate-1', 'kind' => 'reviewed_pilot_occurrence',
            'candidate_id' => 'candidate-1', 'rule_id' => 'rule-1', 'target_text' => 'word',
            'context_status' => 'applicable', 'selected_outcome' => ['harakat' => [4, 5]],
        ]]];
        $response = [
            'schema_version' => 'assistant-response-v1', 'status' => 'answered', 'locale' => 'en',
            'answer' => 'verified result', 'evidence_ids' => ['pilot:candidate-1'],
            'claims' => [[
                'type' => 'rule_occurrence', 'evidence_id' => 'pilot:candidate-1', 'candidate_id' => 'candidate-1',
                'rule_id' => 'rule-1', 'target_text' => 'word', 'context_status' => 'applicable', 'harakat' => [4, 5],
            ]], 'limitations' => [],
        ];
        $this->assertTrue($validator->validate($response, $evidence, 'en')['valid']);

        $response['claims'][0]['evidence_id'] = 'pilot:unknown';
        $this->assertSame('claim_evidence_missing', $validator->validate($response, $evidence, 'en')['reason']);
        $response['claims'][0]['evidence_id'] = 'pilot:candidate-1';
        $response['claims'][0]['harakat'] = [2];
        $this->assertSame('harakat_not_supported', $validator->validate($response, $evidence, 'en')['reason']);
        $response['claims'][0]['harakat'] = [4, 5];
        $response['claims'][0]['context_status'] = 'unresolved';
        $this->assertSame('rule_claim_not_supported', $validator->validate($response, $evidence, 'en')['reason']);
    }
}
