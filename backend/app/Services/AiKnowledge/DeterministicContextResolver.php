<?php

namespace App\Services\AiKnowledge;

/**
 * Resolves only owner-approved structured outcomes for an explicit local reading context.
 * It never interprets notes, guesses stops, or alters an original Pilot occurrence.
 */
final class DeterministicContextResolver
{
    private const PROFILE = ['riwayah' => 'Hafs an Asim', 'tariq' => 'Al-Shatibiyyah'];

    public function __construct(
        private readonly KnowledgeSnapshot $snapshot,
        private readonly DeterministicRetrievalService $retrieval,
        private readonly SemanticSidecarValidator $sidecarValidator,
    ) {}

    /** Resolve one opaque Candidate ID. */
    public function resolveCandidate(string $candidateId, array $context = []): array
    {
        $sidecar = $this->validatedSidecar();
        if ($sidecar === null) {
            return $this->knowledgeUnavailable();
        }
        $retrieved = $this->retrieval->candidate($candidateId);
        if (($retrieved['status'] ?? null) === 'knowledge_unavailable') {
            return $this->knowledgeUnavailable();
        }
        $occurrence = $retrieved['occurrence'] ?? ($retrieved['occurrences'][0] ?? null);
        if (! is_array($occurrence)) {
            return $this->resolution('unresolved', [
                'candidate_id' => $candidateId,
                'reason' => 'candidate_not_found_in_validated_pilot',
                'interpretation' => 'No candidate record was found; this is not evidence that a Tajweed ruling is absent.',
            ]);
        }
        $record = $sidecar['records'][$candidateId] ?? null;
        if (! is_array($record)) {
            return $this->knowledgeUnavailable('validated_sidecar_candidate_missing');
        }

        return $this->resolveOccurrence($occurrence, $record, $context);
    }

    /** Resolve every eligible candidate returned by deterministic retrieval for one ayah. */
    public function resolveVerse(int $surahNumber, int $ayahNumber, array $context = []): array
    {
        return $this->resolveRetrieved($this->retrieval->byVerse($surahNumber, $ayahNumber), $context);
    }

    /** Resolve every eligible candidate returned for a bounded same-surah ayah range. */
    public function resolveVerseRange(int $surahNumber, int $startAyah, int $endAyah, array $context = []): array
    {
        return $this->resolveRetrieved($this->retrieval->byVerseRange($surahNumber, $startAyah, $endAyah), $context);
    }

    private function resolveRetrieved(array $retrievalResult, array $context): array
    {
        $sidecar = $this->validatedSidecar();
        if ($sidecar === null || ($retrievalResult['status'] ?? null) === 'knowledge_unavailable') {
            return $this->knowledgeUnavailable();
        }
        $occurrences = $retrievalResult['occurrences'] ?? [];
        $results = [];
        foreach ($occurrences as $occurrence) {
            $candidateId = $occurrence['candidate_id'] ?? null;
            $record = is_string($candidateId) ? ($sidecar['records'][$candidateId] ?? null) : null;
            if (! is_array($record)) {
                return $this->knowledgeUnavailable('validated_sidecar_candidate_missing');
            }
            $results[] = $this->resolveOccurrence($occurrence, $record, $context);
        }

        $statuses = array_column($results, 'resolution_status');
        $status = match (true) {
            in_array('knowledge_unavailable', $statuses, true) => 'knowledge_unavailable',
            in_array('unresolved', $statuses, true) => 'unresolved',
            in_array('context_required', $statuses, true) => 'context_required',
            $results === [] => 'unresolved',
            count(array_unique($statuses)) === 1 && $statuses[0] === 'excluded' => 'excluded',
            default => 'applicable',
        };

        return $this->resolution($status, [
            'results' => $results,
            'match_count' => count($results),
            'retrieval_status' => $retrievalResult['retrieval_status'] ?? null,
            'reference_scope' => $retrievalResult['reference_scope'] ?? null,
            'reason' => $results === [] ? 'no_eligible_occurrence_retrieved' : null,
            'interpretation' => $results === []
                ? 'No eligible Pilot candidate was retrieved. This does not establish that Tajweed rulings are absent.'
                : 'Each result has its own explicit context status; no context is shared or inferred between word positions.',
        ]);
    }

    private function resolveOccurrence(array $occurrence, array $record, array $context): array
    {
        $candidateId = $occurrence['candidate_id'];
        $class = $record['semantic_class'] ?? null;
        $original = $record['original_rule_applicability'] ?? [];
        $common = [
            'candidate_id' => $candidateId,
            'semantic_class' => $class,
            'occurrence' => $occurrence,
            'original_rule' => [
                'rule_id' => $original['catalog_rule_id'] ?? null,
                'catalog_status' => $original['catalog_status'] ?? null,
                'definition' => $occurrence['rule'] ?? null,
                'candidate_reviewer_decision' => $original['candidate_reviewer_decision'] ?? null,
                'candidate_review_status' => $original['candidate_review_status'] ?? null,
                'applicability' => 'not_evaluated_without_context',
            ],
            'decision_provenance' => $record['decision_provenance'] ?? null,
        ];

        if ($class === 'excluded' || ($original['potentially_eligible'] ?? true) !== true || ($occurrence['potentially_eligible'] ?? false) !== true) {
            return $this->resolution('excluded', array_merge($common, [
                'reason' => 'candidate_or_rule_is_not_eligible',
                'conditional_outcomes' => [],
            ]));
        }
        if (($unsupported = $this->unsupportedContextReason($context)) !== null) {
            return $this->resolution('unresolved', array_merge($common, ['reason' => $unsupported]));
        }
        if (($record['unknown_context_behavior'] ?? null) === 'never_return_as_eligible_evidence') {
            return $this->resolution('excluded', array_merge($common, ['reason' => 'sidecar_marks_candidate_excluded']));
        }

        $outcomes = $record['approved_contextual_outcomes'] ?? [];
        if ($class === 'unresolved') {
            return $this->resolution('unresolved', array_merge($common, ['reason' => 'sidecar_semantic_class_unresolved']));
        }
        if ($class === 'context_independent_in_supported_profile') {
            $outcome = $outcomes[0] ?? null;

            return is_array($outcome)
                ? $this->resolvedOutcome($common, $outcome)
                : $this->resolution('unresolved', array_merge($common, ['reason' => 'independent_outcome_missing']));
        }

        foreach ($outcomes as $outcome) {
            if (($outcome['result'] ?? null) === 'verbatim_owner_approved_contextual_outcome') {
                return $this->resolution('unresolved', array_merge($common, [
                    'reason' => 'approved_contextual_semantics_are_verbatim_only',
                    'decision_statement' => $record['decision_provenance']['source_statement_verbatim'] ?? null,
                ]));
            }
        }

        $matching = [];
        foreach ($outcomes as $outcome) {
            if (is_array($outcome) && $this->outcomeMatchesContext($outcome, $occurrence, $record, $context)) {
                $matching[] = $outcome;
            }
        }
        if (count($matching) > 1) {
            return $this->resolution('unresolved', array_merge($common, ['reason' => 'context_matches_multiple_approved_outcomes']));
        }
        if (count($matching) === 1) {
            return $this->resolvedOutcome($common, $matching[0]);
        }

        return $this->resolution('context_required', array_merge($common, [
            'reason' => 'explicit_context_for_this_word_position_is_missing_or_unknown',
            'conditional_outcomes' => $outcomes,
            'required_context' => $record['required_context'] ?? null,
        ]));
    }

    private function resolvedOutcome(array $common, array $outcome): array
    {
        $originalRuleId = $common['original_rule']['rule_id'];
        $result = $outcome['result'] ?? null;
        $applicability = $outcome['original_rule_applicability'] ?? null;
        $outcomeRuleId = $outcome['catalog_rule_id'] ?? null;
        if ($result === 'no_cross_word_occurrence' || $result === 'no_silah'
            || in_array($applicability, ['not_applicable', 'not_applicable_as_natural_madd'], true)) {
            $status = in_array($result, ['no_cross_word_occurrence', 'no_silah'], true) ? 'not_applicable' : 'approved_alternative';
        } elseif ($outcomeRuleId === $originalRuleId || $result === 'original_rule_applies' || $result === 'original_catalog_rule') {
            $status = 'applicable';
        } else {
            $status = 'approved_alternative';
        }
        $common['original_rule']['applicability'] = $applicability ?? ($status === 'applicable' ? 'applies' : 'not_applicable');
        $common['selected_outcome'] = $outcome;
        $common['separate_contextual_effects'] = isset($outcome['separate_contextual_effect']) ? [$outcome['separate_contextual_effect']] : [];

        return $this->resolution($status, $common);
    }

    private function outcomeMatchesContext(array $outcome, array $occurrence, array $record, array $context): bool
    {
        $mode = $outcome['context'] ?? null;
        $edgeMode = $this->sameAyahBoundaryMode($occurrence, $record, $context)
            ?? $this->crossAyahBoundaryMode($occurrence, $record, $context);
        $stopMode = $this->stopMode($occurrence, $record, $context);

        return match ($mode) {
            'wasl', 'wasl_across_recorded_word_boundary', 'wasl_on_qualifying_pronoun_haa' => $edgeMode === 'wasl',
            'waqf_on_left_word' => $edgeMode === 'waqf' || $stopMode === 'pure_sukoon',
            'waqf_on_pronoun_haa', 'waqf_with_arid_sukoon', 'waqf_on_final_hamzah_with_pure_sukoon' => $stopMode === 'pure_sukoon',
            default => false,
        };
    }

    private function sameAyahBoundaryMode(array $occurrence, array $record, array $context): ?string
    {
        $anchors = $record['text_anchors'] ?? [];
        $leftSpan = $anchors['word_span'] ?? null;
        $rightSpan = $this->nextWordSpan($occurrence, $anchors);
        if (! is_array($leftSpan) || ! is_array($rightSpan)) {
            return null;
        }
        foreach (($context['word_boundaries'] ?? []) as $boundary) {
            if (($boundary['surah_number'] ?? null) === $occurrence['surah_number']
                && ($boundary['ayah_number'] ?? null) === $occurrence['ayah_number']
                && ($boundary['left_word_span'] ?? null) === $leftSpan
                && ($boundary['right_word_span'] ?? null) === $rightSpan) {
                return $boundary['mode'];
            }
        }

        return null;
    }

    private function crossAyahBoundaryMode(array $occurrence, array $record, array $context): ?string
    {
        $anchors = $record['text_anchors'] ?? [];
        $leftSpan = $anchors['word_span'] ?? null;
        if (! is_array($leftSpan) || ($anchors['next_word_text'] ?? null) !== null) {
            return null;
        }
        foreach (($context['cross_ayah_boundaries'] ?? []) as $boundary) {
            if (($boundary['left_surah_number'] ?? null) !== $occurrence['surah_number']
                || ($boundary['left_ayah_number'] ?? null) !== $occurrence['ayah_number']
                || ($boundary['left_word_span'] ?? null) !== $leftSpan) {
                continue;
            }
            $leftVerse = $this->snapshot->findVerse($boundary['left_surah_number'], $boundary['left_ayah_number']);
            $rightVerse = $this->snapshot->findVerse($boundary['right_surah_number'] ?? 0, $boundary['right_ayah_number'] ?? 0);
            if (! is_array($leftVerse) || ! is_array($rightVerse)
                || ($boundary['right_surah_number'] ?? null) !== $boundary['left_surah_number']
                || ($boundary['right_ayah_number'] ?? null) !== $boundary['left_ayah_number'] + 1
                || ($boundary['right_word_span'] ?? null) !== $this->firstWordSpan($rightVerse['text_uthmani'])) {
                continue;
            }
            $leftTokens = $this->wordSpans($leftVerse['text_uthmani']);
            if (($leftTokens[array_key_last($leftTokens)]['span'] ?? null) !== $leftSpan) {
                continue;
            }

            return $boundary['mode'];
        }

        return null;
    }

    private function stopMode(array $occurrence, array $record, array $context): ?string
    {
        $wordSpan = $record['text_anchors']['word_span'] ?? null;
        foreach (($context['stops'] ?? []) as $stop) {
            if (($stop['surah_number'] ?? null) === $occurrence['surah_number']
                && ($stop['ayah_number'] ?? null) === $occurrence['ayah_number']
                && ($stop['word_span'] ?? null) === $wordSpan) {
                return $stop['mode'];
            }
        }

        return null;
    }

    private function nextWordSpan(array $occurrence, array $anchors): ?array
    {
        if (! is_string($anchors['next_word_text'] ?? null)) {
            return null;
        }
        $verse = $this->snapshot->findVerse($occurrence['surah_number'], $occurrence['ayah_number']);
        if (! is_array($verse)) {
            return null;
        }
        $tokens = $this->wordSpans($verse['text_uthmani']);
        foreach ($tokens as $index => $token) {
            if ($token['span'] === ($anchors['word_span'] ?? null)) {
                return $tokens[$index + 1]['span'] ?? null;
            }
        }

        return null;
    }

    private function firstWordSpan(string $text): ?array
    {
        return $this->wordSpans($text)[0]['span'] ?? null;
    }

    private function wordSpans(string $text): array
    {
        preg_match_all('/\S+/u', $text, $matches, PREG_OFFSET_CAPTURE);
        $words = [];
        foreach ($matches[0] as [$word, $byteOffset]) {
            $start = mb_strlen(substr($text, 0, $byteOffset), 'UTF-8');
            $words[] = ['text' => $word, 'span' => [$start, $start + mb_strlen($word, 'UTF-8')]];
        }

        return $words;
    }

    private function unsupportedContextReason(array $context): ?string
    {
        if (isset($context['profile'])) {
            if (! is_array($context['profile']) || ($context['profile']['riwayah'] ?? null) !== self::PROFILE['riwayah']
                || ($context['profile']['tariq'] ?? null) !== self::PROFILE['tariq']) {
                return 'reading_profile_not_supported';
            }
        }
        if (isset($context['word_boundaries']) && ! is_array($context['word_boundaries'])) {
            return 'unsupported_or_malformed_word_boundary_context';
        }
        foreach (($context['word_boundaries'] ?? []) as $boundary) {
            if (! is_array($boundary) || ! in_array($boundary['mode'] ?? null, ['wasl', 'waqf', 'unknown'], true)
                || ! is_array($boundary['left_word_span'] ?? null) || ! is_array($boundary['right_word_span'] ?? null)) {
                return 'unsupported_or_malformed_word_boundary_context';
            }
        }
        if (isset($context['cross_ayah_boundaries']) && ! is_array($context['cross_ayah_boundaries'])) {
            return 'unsupported_or_malformed_cross_ayah_context';
        }
        foreach (($context['cross_ayah_boundaries'] ?? []) as $boundary) {
            if (! is_array($boundary) || ! in_array($boundary['mode'] ?? null, ['wasl', 'unknown'], true)
                || ! is_array($boundary['left_word_span'] ?? null) || ! is_array($boundary['right_word_span'] ?? null)) {
                return 'unsupported_or_malformed_cross_ayah_context';
            }
        }
        if (isset($context['stops']) && ! is_array($context['stops'])) {
            return 'unsupported_or_malformed_stop_context';
        }
        foreach (($context['stops'] ?? []) as $stop) {
            if (! is_array($stop) || ! in_array($stop['mode'] ?? null, ['pure_sukoon', 'other_waqf', 'unknown'], true)
                || ! is_array($stop['word_span'] ?? null)) {
                return 'unsupported_or_malformed_stop_context';
            }
            if (($stop['mode'] ?? null) === 'other_waqf') {
                return 'waqf_mode_not_approved_for_resolution';
            }
        }

        return null;
    }

    private function validatedSidecar(): ?array
    {
        $result = $this->sidecarValidator->validate($this->snapshot);

        return ($result['valid'] ?? false) ? $result : null;
    }

    private function knowledgeUnavailable(string $reason = 'semantic_knowledge_unavailable'): array
    {
        return $this->resolution('knowledge_unavailable', ['reason' => $reason]);
    }

    private function resolution(string $status, array $payload = []): array
    {
        return array_merge(['resolution_status' => $status], $payload);
    }
}
