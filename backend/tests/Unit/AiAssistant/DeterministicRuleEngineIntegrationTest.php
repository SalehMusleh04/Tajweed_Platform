<?php

namespace Tests\Unit\AiAssistant;

use App\Services\AiAssistant\AssistantOrchestrator;
use Tests\TestCase;

class DeterministicRuleEngineIntegrationTest extends TestCase
{
    public function test_assistant_answers_an_outside_pilot_madd_question_from_computed_evidence(): void
    {
        $result = app(AssistantOrchestrator::class)->answer(
            'ما حكم المد في 2:4 «مَآ أُنزِلَ»؟',
            'ar',
            'guest',
        );

        $this->assertSame('answered', $result['body']['status']);
        $this->assertTrue($result['charge']);
        $this->assertNotEmpty($result['evidence']['items']);
        $this->assertContains('computed_candidate_not_manually_reviewed', $result['body']['limitations']);
        $this->assertContains('computed_rule_candidate', array_column($result['body']['claims'], 'type'));
        $this->assertStringContainsString('لم يُراجع يدوياً ضمن Pilot', $result['body']['answer']);
        $this->assertStringContainsString('عند الوصل', $result['body']['answer']);
        $this->assertStringNotContainsString('pilot:', implode(',', $result['body']['evidence_ids']));
    }

    public function test_assistant_selects_tanween_before_lam_in_outside_pilot_phrase(): void
    {
        $result = app(AssistantOrchestrator::class)->answer(
            "\u{0645}\u{0627} \u{062D}\u{0643}\u{0645} \u{0627}\u{0644}\u{062A}\u{0646}\u{0648}\u{064A}\u{0646} \u{0641}\u{064A} \u{0647}\u{062F}\u{0649} \u{0644}\u{0644}\u{0645}\u{062A}\u{0642}\u{064A}\u{0646}\u{061F}",
            'ar',
            'guest',
        );

        $this->assertSame('answered', $result['body']['status']);
        $this->assertSame('idgham-bila-ghunnah-tanween.1', $result['body']['claims'][0]['rule_id']);
        $this->assertSame("\u{062F}\u{064B}\u{0649} \u{0644}\u{0651}\u{0650}", $result['body']['claims'][0]['target_text']);
        $this->assertContains('computed_candidate_not_manually_reviewed', $result['body']['limitations']);
        $this->assertCount(2, $result['body']['claims']);
        $this->assertFalse(str_contains($result['body']['answer'], "\n"));
    }

    public function test_new_quran_phrase_overrides_prior_verse_context(): void
    {
        $orchestrator = app(AssistantOrchestrator::class);
        $first = $orchestrator->answer(
            "\u{0645}\u{0627} \u{062D}\u{0643}\u{0645} \u{0627}\u{0644}\u{062A}\u{0646}\u{0648}\u{064A}\u{0646} \u{0641}\u{064A} \u{0647}\u{062F}\u{0649} \u{0644}\u{0644}\u{0645}\u{062A}\u{0642}\u{064A}\u{0646}\u{061F}",
            'ar',
            'guest',
        );
        $second = $orchestrator->answer(
            "\u{0645}\u{0627} \u{062D}\u{0643}\u{0645} \u{0627}\u{0644}\u{0646}\u{0648}\u{0646} \u{0642}\u{0628}\u{0644} \u{0627}\u{0644}\u{0628}\u{0627}\u{0621} \u{0641}\u{064A} \u{0645}\u{0650}\u{0646} \u{0628}\u{064E}\u{0639}\u{0652}\u{062F}\u{0650}\u{061F}",
            'ar',
            'guest',
            [],
            $first['context_state'],
        );

        $ruleIds = array_column($second['body']['claims'], 'rule_id');
        $references = array_map(static fn (array $claim): string => $claim['surah_number'].':'.$claim['ayah_number'], $second['body']['claims']);
        $this->assertSame('answered', $second['body']['status']);
        $this->assertContains('iqlab-noon.1', $ruleIds);
        $this->assertNotContains('2:2', $references);
    }

    public function test_single_ruling_question_about_two_words_prefers_the_verified_cross_word_rule(): void
    {
        $result = app(AssistantOrchestrator::class)->answer(
            "\u{0634}\u{0648} \u{0627}\u{0644}\u{062D}\u{0643}\u{0645} \u{0641}\u{064A} \u{0644}\u{0627} \u{0623}\u{0642}\u{0633}\u{0645}\u{061F}",
            'ar',
            'guest',
        );

        $this->assertSame('answered', $result['body']['status']);
        $ruleIds = array_values(array_unique(array_column($result['body']['claims'], 'rule_id')));
        $this->assertSame(['madd-munfasil.1'], $ruleIds, json_encode(array_map(
            static fn (array $claim): array => [$claim['rule_id'] ?? null, $claim['target_text'] ?? null, $claim['span'] ?? null],
            $result['body']['claims'],
        ), JSON_UNESCAPED_UNICODE));
        $this->assertNotContains('tafkheem-rank-4-jazari.1', array_column($result['body']['claims'], 'rule_id'));
        $this->assertContains('computed_candidate_not_manually_reviewed', $result['body']['limitations']);
        $this->assertStringContainsString("\u{0623}\u{064F}\u{0642}\u{0652}\u{0633}", $result['body']['answer']);
    }

    public function test_iqlab_explanation_uses_the_matched_ba_not_the_inconsistent_catalog_label(): void
    {
        $result = app(AssistantOrchestrator::class)->answer(
            "\u{0645}\u{0627} \u{062D}\u{0643}\u{0645} \u{0627}\u{0644}\u{0646}\u{0648}\u{0646} \u{0642}\u{0628}\u{0644} \u{0627}\u{0644}\u{0628}\u{0627}\u{0621} \u{0641}\u{064A} \u{0645}\u{0650}\u{0646} \u{0628}\u{064E}\u{0639}\u{0652}\u{062F}\u{0650}\u{061F}",
            'ar',
            'guest',
        );

        $this->assertSame('answered', $result['body']['status']);
        $this->assertContains('iqlab-noon.1', array_column($result['body']['claims'], 'rule_id'));
        $this->assertStringContainsString("\u{0627}\u{0644}\u{0628}\u{0627}\u{0621}", $result['body']['answer']);
        $this->assertStringNotContainsString("\u{0627}\u{0644}\u{0645}\u{064A}\u{0645}", $result['body']['answer']);
    }
}
