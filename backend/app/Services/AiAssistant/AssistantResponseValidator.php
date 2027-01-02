<?php

namespace App\Services\AiAssistant;

final class AssistantResponseValidator
{
    private const KEYS = ['schema_version', 'status', 'locale', 'answer', 'evidence_ids', 'claims', 'limitations'];

    public function validate(array $response, array $evidence, string $locale): array
    {
        if (array_diff(array_keys($response), self::KEYS) !== [] || ($response['schema_version'] ?? null) !== 'assistant-response-v1'
            || ! in_array($response['status'] ?? null, ['answered', 'clarification_needed', 'unsupported', 'out_of_scope', 'knowledge_unavailable'], true)
            || ($response['locale'] ?? null) !== $locale || ! is_string($response['answer'] ?? null)
            || mb_strlen($response['answer'], 'UTF-8') > (int) config('ai_assistant.maximum_response_length', 4000)
            || ! is_array($response['evidence_ids'] ?? null) || ! is_array($response['claims'] ?? null)
            || ! is_array($response['limitations'] ?? null)) {
            return ['valid' => false, 'reason' => 'response_schema_invalid'];
        }
        $items = [];
        foreach (($evidence['items'] ?? []) as $item) {
            if (is_string($item['evidence_id'] ?? null)) {
                $items[$item['evidence_id']] = $item;
            }
        }
        foreach ($response['evidence_ids'] as $id) {
            if (! is_string($id) || ! isset($items[$id])) {
                return ['valid' => false, 'reason' => 'unknown_evidence_id'];
            }
        }
        foreach ($response['claims'] as $claim) {
            if (! is_array($claim) || ! is_string($claim['evidence_id'] ?? null) || ! isset($items[$claim['evidence_id']])) {
                return ['valid' => false, 'reason' => 'claim_evidence_missing'];
            }
            $item = $items[$claim['evidence_id']];
            if (($claim['type'] ?? null) === 'verse_text') {
                if (($item['kind'] ?? null) !== 'quran_verse' || ($claim['text'] ?? null) !== ($item['text_uthmani'] ?? null)) {
                    return ['valid' => false, 'reason' => 'quran_text_not_exact'];
                }
            } elseif (($claim['type'] ?? null) === 'rule_occurrence') {
                if (($item['kind'] ?? null) !== 'reviewed_pilot_occurrence' || ($item['context_status'] ?? null) !== ($claim['context_status'] ?? null)
                    || ($item['candidate_id'] ?? null) !== ($claim['candidate_id'] ?? null)
                    || ($item['rule_id'] ?? null) !== ($claim['rule_id'] ?? null)
                    || ($item[$locale === 'ar' ? 'rule_name' : 'rule_name_en'] ?? null) !== ($claim['rule_name'] ?? null)
                    || ($item['surah_number'] ?? null) !== ($claim['surah_number'] ?? null)
                    || ($item['ayah_number'] ?? null) !== ($claim['ayah_number'] ?? null)
                    || ($item['word_text'] ?? null) !== ($claim['word_text'] ?? null)
                    || ($item['target_text'] ?? null) !== ($claim['target_text'] ?? null)
                    || ! in_array($item['context_status'], ['applicable', 'approved_alternative', 'not_applicable'], true)) {
                    return ['valid' => false, 'reason' => 'rule_claim_not_supported'];
                }
                $approvedHarakat = $item['selected_outcome']['harakat'] ?? null;
                if (array_key_exists('harakat', $claim) && $claim['harakat'] !== $approvedHarakat) {
                    return ['valid' => false, 'reason' => 'harakat_not_supported'];
                }
            } elseif (($claim['type'] ?? null) === 'platform_fact') {
                if (($item['kind'] ?? null) !== 'platform_fact' || ($item['fact_id'] ?? null) !== ($claim['fact_id'] ?? null)
                    || ($item['text'] ?? null) !== ($claim['text'] ?? null)) {
                    return ['valid' => false, 'reason' => 'platform_fact_not_supported'];
                }
            } elseif (($claim['type'] ?? null) === 'rule_catalog') {
                $condition = $locale === 'ar' ? ($item['condition'] ?? null) : ($item['english_condition'] ?? null);
                if (($item['kind'] ?? null) !== 'rule_catalog_entry' || ($item['status'] ?? null) !== 'stable'
                    || ($item['rule_id'] ?? null) !== ($claim['rule_id'] ?? null)
                    || ($item['rule_name'] ?? null) !== ($claim['rule_name'] ?? null)
                    || $condition !== ($claim['condition'] ?? null)) {
                    return ['valid' => false, 'reason' => 'catalog_rule_not_supported'];
                }
            } elseif (($claim['type'] ?? null) === 'computed_rule_candidate') {
                if (($item['kind'] ?? null) !== 'computed_rule_candidate'
                    || ($item['status'] ?? null) !== 'computed_candidate'
                    || ($item['review_status'] ?? null) !== 'not_manually_reviewed'
                    || ($item['candidate_id'] ?? null) !== ($claim['candidate_id'] ?? null)
                    || ($item['rule_id'] ?? null) !== ($claim['rule_id'] ?? null)
                    || ($item['surah_number'] ?? null) !== ($claim['surah_number'] ?? null)
                    || ($item['ayah_number'] ?? null) !== ($claim['ayah_number'] ?? null)
                    || ($item['target_text'] ?? null) !== ($claim['target_text'] ?? null)
                    || ($item['span'] ?? null) !== ($claim['span'] ?? null)
                    || ! in_array($item['context_status'] ?? null, ['computed_candidate', 'context_required', 'applicable'], true)) {
                    return ['valid' => false, 'reason' => 'computed_candidate_not_supported'];
                }
            } elseif (($claim['type'] ?? null) === 'conditional_rule') {
                if (($item['kind'] ?? null) !== 'reviewed_pilot_occurrence'
                    || ($item['context_status'] ?? null) !== 'context_required'
                    || ($item['candidate_id'] ?? null) !== ($claim['candidate_id'] ?? null)
                    || ($item['rule_id'] ?? null) !== ($claim['rule_id'] ?? null)
                    || ($item[$locale === 'ar' ? 'rule_name' : 'rule_name_en'] ?? null) !== ($claim['rule_name'] ?? null)
                    || ($item['word_text'] ?? null) !== ($claim['word_text'] ?? null)
                    || ($item['surah_number'] ?? null) !== ($claim['surah_number'] ?? null)
                    || ($item['ayah_number'] ?? null) !== ($claim['ayah_number'] ?? null)
                    || ($item['conditional_outcomes'] ?? null) !== ($claim['conditional_outcomes'] ?? null)) {
                    return ['valid' => false, 'reason' => 'conditional_rule_not_supported'];
                }
            } else {
                return ['valid' => false, 'reason' => 'claim_type_not_allowed'];
            }
        }

        return ['valid' => true, 'response' => $response];
    }
}
