<?php

namespace App\Services\AiAssistant;

/** Validates an untrusted provider envelope; valid drafts are still never trusted as facts. */
final class ModelDraftValidator
{
    public function validate(array $draft, array $evidence, string $locale): array
    {
        if (array_diff(array_keys($draft), ['schema_version', 'status', 'intent', 'locale', 'segments', 'limitations', 'understanding']) !== []
            || ($draft['schema_version'] ?? null) !== 'assistant-draft-v1'
            || ! in_array($draft['intent'] ?? null, ['general_tajweed', 'verse_or_word_question', 'rule_explanation', 'quran_lookup', 'wasl_waqf', 'follow_up', 'platform_usage', 'ambiguous', 'unsupported', 'out_of_scope'], true)
            || ! in_array($draft['status'] ?? null, ['answered', 'clarification_needed', 'unsupported', 'partial'], true)
            || ($draft['locale'] ?? null) !== $locale || ! is_array($draft['segments'] ?? null)
            || ! is_array($draft['limitations'] ?? null) || count($draft['segments']) > 12) {
            return ['valid' => false, 'reason' => 'draft_schema_invalid'];
        }
        if (isset($draft['understanding'])) {
            $understanding = $draft['understanding'];
            if (! is_array($understanding)
                || array_diff(array_keys($understanding), ['reference_text', 'target_text', 'context_mode', 'needs_clarification', 'clarification_focus']) !== []
                || ! in_array($understanding['context_mode'] ?? null, ['new_question', 'follow_up', 'wasl', 'waqf', 'unknown'], true)
                || ! is_bool($understanding['needs_clarification'] ?? null)
                || ! $this->nullableBoundedString($understanding['reference_text'] ?? null, 160)
                || ! $this->nullableBoundedString($understanding['target_text'] ?? null, 80)
                || ! $this->nullableBoundedString($understanding['clarification_focus'] ?? null, 160)) {
                return ['valid' => false, 'reason' => 'draft_understanding_invalid'];
            }
        }
        $allowedIds = array_column($evidence['items'] ?? [], 'evidence_id');
        foreach ($draft['segments'] as $segment) {
            if (! is_array($segment) || array_diff(array_keys($segment), ['kind', 'text', 'evidence_ids']) !== []
                || ($segment['kind'] ?? null) !== 'explanation' || ! is_string($segment['text'] ?? null)
                || mb_strlen($segment['text'], 'UTF-8') > 500 || ! is_array($segment['evidence_ids'] ?? null)) {
                return ['valid' => false, 'reason' => 'draft_segment_invalid'];
            }
            foreach ($segment['evidence_ids'] as $id) {
                if (! is_string($id) || ! in_array($id, $allowedIds, true)) {
                    return ['valid' => false, 'reason' => 'unknown_evidence_id'];
                }
            }
        }

        return ['valid' => true, 'draft' => $draft, 'warning' => 'Draft prose is untrusted and must not render sensitive facts.'];
    }

    private function nullableBoundedString(mixed $value, int $maximum): bool
    {
        return $value === null || (is_string($value) && mb_strlen($value, 'UTF-8') <= $maximum);
    }
}
