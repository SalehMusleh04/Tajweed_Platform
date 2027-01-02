<?php

namespace App\Services\AiKnowledge;

/**
 * Internal, read-only retrieval over one integrity-validated knowledge snapshot.
 * This service selects evidence; it does not infer Tajweed or recitation context.
 */
final class DeterministicRetrievalService
{
    private const MAX_RANGE_LENGTH = 20;

    public function __construct(private readonly KnowledgeSnapshot $snapshot) {}

    /** Return the exact Tanzil verse for any valid Quran reference. */
    public function verse(int $surahNumber, int $ayahNumber): array
    {
        $availability = $this->knowledgeAvailability();
        if (! $this->quranIsAvailable()) {
            return $this->result('knowledge_unavailable', [
                'reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber],
                'reference_scope' => 'unknown',
                'knowledge_availability' => $availability,
                'retrieval_status' => 'knowledge_unavailable',
                'match_count' => null,
            ]);
        }
        $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
        if ($verse === null) {
            return $this->result('invalid_reference', [
                'reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber],
                'reference_scope' => 'invalid',
                'knowledge_availability' => $availability,
                'retrieval_status' => 'invalid_reference',
                'match_count' => null,
            ]);
        }

        return $this->result('found', [
            'verse' => $verse,
            'coverage' => $this->coverageForVerse($surahNumber, $ayahNumber),
            'reference_scope' => $this->referenceScope([$surahNumber => [$ayahNumber]]),
            'knowledge_availability' => $availability,
            'retrieval_status' => 'text_found',
            'match_count' => null,
        ]);
    }

    /** Return an inclusive contiguous range from one surah, bounded to 20 verses. */
    public function verseRange(int $surahNumber, int $startAyah, int $endAyah): array
    {
        if ($startAyah < 1 || $endAyah < $startAyah || $endAyah - $startAyah + 1 > self::MAX_RANGE_LENGTH) {
            return $this->result('invalid_request', [
                'range' => ['surah_number' => $surahNumber, 'start_ayah' => $startAyah, 'end_ayah' => $endAyah, 'maximum_verses' => self::MAX_RANGE_LENGTH],
                'reference_scope' => 'invalid',
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'invalid_request',
                'match_count' => null,
            ]);
        }

        if (! $this->quranIsAvailable()) {
            return $this->result('knowledge_unavailable', [
                'range' => ['surah_number' => $surahNumber, 'start_ayah' => $startAyah, 'end_ayah' => $endAyah],
                'reference_scope' => 'unknown',
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'knowledge_unavailable',
                'match_count' => null,
            ]);
        }

        if ($surahNumber < 1 || $surahNumber > 114) {
            return $this->result('invalid_reference', [
                'reference' => ['surah_number' => $surahNumber],
                'reference_scope' => 'invalid',
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'invalid_reference',
                'match_count' => 0,
                'verses' => [],
                'occurrences' => [],
            ]);
        }

        $verses = [];
        $coverage = [];
        for ($ayah = $startAyah; $ayah <= $endAyah; $ayah++) {
            $verse = $this->snapshot->findVerse($surahNumber, $ayah);
            if ($verse === null) {
                return $this->result('invalid_reference', [
                    'missing_reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayah],
                    'reference_scope' => 'invalid',
                    'knowledge_availability' => $this->knowledgeAvailability(),
                    'retrieval_status' => 'invalid_reference',
                    'match_count' => null,
                ]);
            }
            $verses[] = $verse;
            $coverage[] = $this->coverageForVerse($surahNumber, $ayah);
        }

        return $this->result('found', [
            'verses' => $verses,
            'coverage' => $coverage,
            'reference_scope' => $this->referenceScope([$surahNumber => range($startAyah, $endAyah)]),
            'knowledge_availability' => $this->knowledgeAvailability(),
            'retrieval_status' => 'text_found',
            'match_count' => null,
        ]);
    }

    /** Return every eligible Pilot occurrence attached to one exact Quran verse. */
    public function byVerse(int $surahNumber, int $ayahNumber): array
    {
        return $this->byVerseRange($surahNumber, $ayahNumber, $ayahNumber);
    }

    /**
     * Return every eligible Pilot occurrence in an inclusive, contiguous range in one surah.
     * No contextual or Tajweed conditions are inferred; source-eligible overlaps are preserved.
     */
    public function byVerseRange(int $surahNumber, int $startAyah, int $endAyah): array
    {
        if ($startAyah < 1 || $endAyah < $startAyah || $endAyah - $startAyah + 1 > self::MAX_RANGE_LENGTH) {
            return $this->result('invalid_request', [
                'range' => ['surah_number' => $surahNumber, 'start_ayah' => $startAyah, 'end_ayah' => $endAyah, 'maximum_verses' => self::MAX_RANGE_LENGTH],
                'reference_scope' => 'invalid',
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'invalid_request',
                'match_count' => null,
                'occurrences' => [],
            ]);
        }

        if (! $this->quranIsAvailable()) {
            return $this->result('knowledge_unavailable', [
                'range' => ['surah_number' => $surahNumber, 'start_ayah' => $startAyah, 'end_ayah' => $endAyah],
                'reference_scope' => 'unknown',
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'knowledge_unavailable',
                'match_count' => 0,
                'verses' => [],
                'occurrences' => [],
            ]);
        }

        if ($surahNumber < 1 || $surahNumber > 114) {
            return $this->result('invalid_reference', [
                'reference' => ['surah_number' => $surahNumber],
                'reference_scope' => 'invalid',
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'invalid_reference',
                'match_count' => 0,
                'verses' => [],
                'occurrences' => [],
            ]);
        }

        $verses = [];
        for ($ayahNumber = $startAyah; $ayahNumber <= $endAyah; $ayahNumber++) {
            $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
            if ($verse === null) {
                return $this->result('invalid_reference', [
                    'missing_reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber],
                    'reference_scope' => 'invalid',
                    'knowledge_availability' => $this->knowledgeAvailability(),
                    'retrieval_status' => 'invalid_reference',
                    'match_count' => 0,
                    'verses' => $verses,
                    'occurrences' => [],
                ]);
            }
            $verses[] = $verse;
        }

        $reference = [$surahNumber => range($startAyah, $endAyah)];
        $scope = $this->referenceScope($reference);
        $data = $this->retrievalData();
        $coverage = [
            'reference_scope' => $scope,
            'pilot_surahs' => [108, 109, 110, 111, 112, 113, 114],
            'range' => ['surah_number' => $surahNumber, 'start_ayah' => $startAyah, 'end_ayah' => $endAyah],
        ];

        if ($data === null) {
            return $this->result('knowledge_unavailable', [
                'range' => $coverage['range'],
                'verses' => $verses,
                'coverage' => $coverage,
                'reference_scope' => $scope,
                'knowledge_availability' => $this->knowledgeAvailability(),
                'retrieval_status' => 'knowledge_unavailable',
                'match_count' => 0,
                'occurrences' => [],
                'interpretation' => 'Occurrence data is unavailable; this does not mean Tajweed rulings are absent.',
            ]);
        }

        if ($scope === 'outside_pilot') {
            return $this->result('outside_pilot', [
                'range' => $coverage['range'],
                'verses' => $verses,
                'coverage' => $coverage,
                'reference_scope' => $scope,
                'knowledge_availability' => ['status' => 'available'],
                'retrieval_status' => 'outside_pilot',
                'match_count' => 0,
                'occurrences' => [],
                'interpretation' => 'The exact Quran text is available, but this reference is outside Pilot occurrence scope.',
            ]);
        }

        $ayahNumbers = array_fill_keys(range($startAyah, $endAyah), true);
        $matches = array_values(array_filter($this->eligibleCandidates($data), static fn (array $candidate): bool => $candidate['surah_number'] === $surahNumber && isset($ayahNumbers[$candidate['ayah_number']])));
        usort($matches, static fn (array $left, array $right): int => [$left['surah_number'], $left['ayah_number'], $left['span']['start_code_point'], $left['span']['end_code_point'], $left['candidate_id']] <=> [$right['surah_number'], $right['ayah_number'], $right['span']['start_code_point'], $right['span']['end_code_point'], $right['candidate_id']]);
        $occurrences = array_map(fn (array $candidate): array => $this->projectCandidate($candidate, $data['identity']), $matches);
        $status = $matches === [] ? 'no_reviewed_occurrence' : 'found';

        return $this->result($status, [
            'range' => $coverage['range'],
            'verses' => $verses,
            'coverage' => $coverage,
            'reference_scope' => $scope,
            'knowledge_availability' => ['status' => 'available'],
            'retrieval_status' => $matches === [] ? 'no_matches' : 'matches_found',
            'match_count' => count($matches),
            'occurrences' => $occurrences,
            'interpretation' => 'A missing occurrence is not evidence that a Tajweed ruling is absent. Contextual applicability is not evaluated.',
        ]);
    }

    /** Resolve an opaque Candidate ID without parsing its text or suffix. */
    public function candidate(string $candidateId): array
    {
        $data = $this->retrievalData();
        if ($data === null) {
            return $this->unavailable();
        }
        $candidate = $data['candidates'][$candidateId] ?? null;
        if ($candidate === null) {
            return $this->result('not_found', ['selector' => ['candidate_id' => $candidateId]]);
        }
        if (! $candidate['potentially_eligible']) {
            return $this->result('excluded', [
                'selector' => ['candidate_id' => $candidateId],
                'occurrence' => $this->projectCandidate($candidate, $data['identity']),
                'exclusion_reasons' => $candidate['exclusion_reasons'],
            ]);
        }

        return $this->result('found', ['occurrences' => [$this->projectCandidate($candidate, $data['identity'])]]);
    }

    /** Find eligible occurrences by an exact catalog Rule ID. */
    public function byRule(string $ruleId, ?int $surahNumber = null, ?int $ayahNumber = null): array
    {
        $data = $this->retrievalData();
        if ($data === null) {
            return $this->unavailable();
        }
        if (! isset($data['rules'][$ruleId])) {
            return $this->result('unknown_rule', ['selector' => ['rule_id' => $ruleId]]);
        }
        if (($data['rules'][$ruleId]['status'] ?? null) !== 'stable') {
            return $this->result('excluded', ['selector' => ['rule_id' => $ruleId], 'rule' => $data['rules'][$ruleId], 'exclusion_reason' => 'rule_status_not_stable']);
        }
        $referenceError = $this->validateOptionalReference($surahNumber, $ayahNumber);
        if ($referenceError !== null) {
            return $referenceError;
        }

        $matches = array_values(array_filter($this->eligibleCandidates($data), static function (array $candidate) use ($ruleId, $surahNumber, $ayahNumber): bool {
            return $candidate['rule_id'] === $ruleId
                && ($surahNumber === null || $candidate['surah_number'] === $surahNumber)
                && ($ayahNumber === null || $candidate['ayah_number'] === $ayahNumber);
        }));

        return $this->occurrenceResult($matches, $data, ['rule_id' => $ruleId], $surahNumber, $ayahNumber);
    }

    /** Match the exact stored word_text; repeated word positions are returned separately. */
    public function byWord(int $surahNumber, int $ayahNumber, string $wordText): array
    {
        if (! extension_loaded('mbstring')) {
            return $this->unavailable();
        }
        if ($wordText === '' || ! mb_check_encoding($wordText, 'UTF-8')) {
            return $this->result('invalid_request', ['selector' => ['word_text' => $wordText]]);
        }
        $data = $this->retrievalData();
        if ($data === null) {
            return $this->unavailable();
        }
        $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
        if ($verse === null) {
            return $this->result('invalid_reference', ['reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber]]);
        }
        if (! $this->isPilotReference($surahNumber, $ayahNumber)) {
            return $this->result('outside_pilot', ['verse' => $verse, 'coverage' => $this->coverageForVerse($surahNumber, $ayahNumber)]);
        }

        $wordRanges = $this->findAllLiteralRanges($verse['text_uthmani'], $wordText);
        $matches = array_values(array_filter($this->eligibleCandidates($data), static fn (array $candidate): bool => $candidate['surah_number'] === $surahNumber && $candidate['ayah_number'] === $ayahNumber && $candidate['word_text'] === $wordText));

        return $this->occurrenceResult($matches, $data, ['word_text' => $wordText], $surahNumber, $ayahNumber, [
            'verse' => $verse,
            'word_matches' => $wordRanges,
            'selector_ambiguous' => count($wordRanges) > 1,
        ]);
    }

    /** Match exact target_text within one Pilot ayah. */
    public function byTarget(int $surahNumber, int $ayahNumber, string $targetText): array
    {
        if (! extension_loaded('mbstring')) {
            return $this->unavailable();
        }
        if ($targetText === '' || ! mb_check_encoding($targetText, 'UTF-8')) {
            return $this->result('invalid_request', ['selector' => ['target_text' => $targetText]]);
        }
        $data = $this->retrievalData();
        if ($data === null) {
            return $this->unavailable();
        }
        $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
        if ($verse === null) {
            return $this->result('invalid_reference', ['reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber]]);
        }
        if (! $this->isPilotReference($surahNumber, $ayahNumber)) {
            return $this->result('outside_pilot', ['verse' => $verse, 'coverage' => $this->coverageForVerse($surahNumber, $ayahNumber)]);
        }

        $matches = array_values(array_filter($this->eligibleCandidates($data), static fn (array $candidate): bool => $candidate['surah_number'] === $surahNumber && $candidate['ayah_number'] === $ayahNumber && $candidate['target_text'] === $targetText));

        return $this->occurrenceResult($matches, $data, ['target_text' => $targetText], $surahNumber, $ayahNumber, ['verse' => $verse]);
    }

    /** Match a stored zero-based, end-exclusive exact target span. */
    public function bySpan(int $surahNumber, int $ayahNumber, int $startCodePoint, int $endCodePoint): array
    {
        if ($startCodePoint < 0 || $endCodePoint <= $startCodePoint) {
            return $this->result('invalid_request', ['span' => ['start_code_point' => $startCodePoint, 'end_code_point' => $endCodePoint]]);
        }
        $data = $this->retrievalData();
        if ($data === null) {
            return $this->unavailable();
        }
        $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
        if ($verse === null) {
            return $this->result('invalid_reference', ['reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber]]);
        }
        if (! $this->isPilotReference($surahNumber, $ayahNumber)) {
            return $this->result('outside_pilot', ['verse' => $verse, 'coverage' => $this->coverageForVerse($surahNumber, $ayahNumber)]);
        }

        $matches = array_values(array_filter($this->eligibleCandidates($data), static fn (array $candidate): bool => $candidate['surah_number'] === $surahNumber && $candidate['ayah_number'] === $ayahNumber && $candidate['span']['start_code_point'] === $startCodePoint && $candidate['span']['end_code_point'] === $endCodePoint));

        return $this->occurrenceResult($matches, $data, ['span' => ['start_code_point' => $startCodePoint, 'end_code_point' => $endCodePoint]], $surahNumber, $ayahNumber, ['verse' => $verse]);
    }

    private function retrievalData(): ?array
    {
        return $this->snapshot->retrievalData();
    }

    private function eligibleCandidates(array $data): array
    {
        return array_values(array_filter($data['candidates'], static fn (array $candidate): bool => $candidate['potentially_eligible']));
    }

    private function occurrenceResult(array $matches, array $data, array $selector, ?int $surahNumber, ?int $ayahNumber, array $extra = []): array
    {
        usort($matches, static fn (array $left, array $right): int => [$left['surah_number'], $left['ayah_number'], $left['span']['start_code_point'], $left['span']['end_code_point'], $left['candidate_id']] <=> [$right['surah_number'], $right['ayah_number'], $right['span']['start_code_point'], $right['span']['end_code_point'], $right['candidate_id']]);
        $occurrences = array_map(fn (array $candidate): array => $this->projectCandidate($candidate, $data['identity']), $matches);
        $coverage = $surahNumber !== null && $ayahNumber !== null ? $this->coverageForVerse($surahNumber, $ayahNumber) : ['status' => 'pilot_limited', 'scope' => [108, 109, 110, 111, 112, 113, 114]];
        $status = ! empty($extra['selector_ambiguous']) ? 'ambiguous' : ($matches === [] ? 'no_reviewed_occurrence' : 'found');
        $retrievalStatus = $matches === [] ? 'no_matches' : 'matches_found';

        return $this->result($status, array_merge([
            'selector' => $selector,
            'occurrences' => $occurrences,
            'coverage' => $coverage,
            'reference_scope' => $surahNumber !== null && $ayahNumber !== null ? $this->referenceScope([$surahNumber => [$ayahNumber]]) : 'pilot_scope',
            'knowledge_availability' => ['status' => 'available', 'snapshot_identity' => $data['identity']],
            'retrieval_status' => $retrievalStatus,
            'match_count' => count($matches),
            'interpretation' => 'A missing occurrence is not evidence that the rule is absent. Contextual applicability is not evaluated.',
        ], $extra));
    }

    private function projectCandidate(array $candidate, string $identity): array
    {
        $targetStart = $candidate['span']['start_code_point'];
        $wordRange = null;
        foreach ($this->findAllLiteralRanges($candidate['context_text'], $candidate['word_text']) as $range) {
            if ($targetStart >= $range['start_code_point'] && $targetStart < $range['end_code_point']) {
                $wordRange = $range;
                break;
            }
        }

        return [
            'candidate_id' => $candidate['candidate_id'],
            'surah_number' => $candidate['surah_number'],
            'surah_name' => $candidate['surah_name'],
            'ayah_number' => $candidate['ayah_number'],
            'word_text' => $candidate['word_text'],
            'word_span' => $wordRange,
            'target_text' => $candidate['target_text'],
            'span' => $candidate['span'],
            'context_text' => $candidate['context_text'],
            'rule' => $candidate['rule'],
            'reviewer_decision' => $candidate['reviewer_decision'],
            'review_status' => $candidate['review_status'],
            'reviewer_notes' => $candidate['reviewer_notes'] ?? null,
            'explanation' => $candidate['explanation'] ?? null,
            'explanation_status' => $candidate['explanation_status'],
            'provenance' => $candidate['provenance'],
            'contextual_applicability' => 'not_evaluated',
            'potentially_eligible' => $candidate['potentially_eligible'],
            'snapshot_identity' => $identity,
        ];
    }

    private function validateOptionalReference(?int $surahNumber, ?int $ayahNumber): ?array
    {
        if ($surahNumber === null && $ayahNumber === null) {
            return null;
        }
        if ($surahNumber === null || $ayahNumber === null) {
            return $this->result('invalid_request', ['reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber]]);
        }
        $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
        if ($verse === null) {
            return $this->result('invalid_reference', ['reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber]]);
        }
        if (! $this->isPilotReference($surahNumber, $ayahNumber)) {
            return $this->result('outside_pilot', ['verse' => $verse, 'coverage' => $this->coverageForVerse($surahNumber, $ayahNumber)]);
        }

        return null;
    }

    private function coverageForVerse(int $surahNumber, int $ayahNumber): array
    {
        return [
            'status' => $this->isPilotReference($surahNumber, $ayahNumber) ? 'in_pilot' : 'outside_pilot',
            'scope' => [108, 109, 110, 111, 112, 113, 114],
            'knowledge_availability' => $this->knowledgeAvailability(),
        ];
    }

    private function quranIsAvailable(): bool
    {
        return ($this->snapshot->validate()['sources']['quran']['status'] ?? null) === 'valid';
    }

    private function knowledgeAvailability(): array
    {
        $data = $this->retrievalData();

        return $data === null
            ? ['status' => 'unavailable', 'reason' => 'validated_pilot_catalog_snapshot_unavailable']
            : ['status' => 'available', 'snapshot_identity' => $data['identity']];
    }

    private function referenceScope(array $references): string
    {
        $inside = false;
        $outside = false;
        foreach ($references as $surahNumber => $ayahNumbers) {
            foreach ($ayahNumbers as $ayahNumber) {
                if ($this->isPilotReference((int) $surahNumber, (int) $ayahNumber)) {
                    $inside = true;
                } else {
                    $outside = true;
                }
            }
        }

        return $inside && $outside ? 'mixed' : ($inside ? 'in_pilot' : 'outside_pilot');
    }

    private function isPilotReference(int $surahNumber, int $ayahNumber): bool
    {
        return $surahNumber >= 108 && $surahNumber <= 114 && $ayahNumber >= 1 && $ayahNumber <= [108 => 3, 109 => 6, 110 => 3, 111 => 5, 112 => 4, 113 => 5, 114 => 6][$surahNumber];
    }

    private function findAllLiteralRanges(string $text, string $needle): array
    {
        if ($needle === '' || ! mb_check_encoding($text, 'UTF-8') || ! mb_check_encoding($needle, 'UTF-8')) {
            return [];
        }
        $ranges = [];
        $offset = 0;
        $textLength = mb_strlen($text, 'UTF-8');
        $needleLength = mb_strlen($needle, 'UTF-8');
        while (($position = mb_strpos($text, $needle, $offset, 'UTF-8')) !== false) {
            $ranges[] = ['start_code_point' => $position, 'end_code_point' => $position + $needleLength];
            $offset = $position + max(1, $needleLength);
            if ($offset >= $textLength) {
                break;
            }
        }

        return $ranges;
    }

    private function unavailable(): array
    {
        return $this->result('knowledge_unavailable', ['coverage' => ['status' => 'unavailable']]);
    }

    private function result(string $status, array $payload = []): array
    {
        $snapshot = $this->snapshot->validate();

        return array_merge([
            'status' => $status,
            'snapshot_identity' => $this->snapshot->retrievalData()['identity'] ?? null,
            'source_status' => $snapshot['sources'] ?? [],
        ], $payload);
    }
}
