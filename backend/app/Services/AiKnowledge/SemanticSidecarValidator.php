<?php

namespace App\Services\AiKnowledge;

use JsonException;

/**
 * Read-only integrity validation for the owner-reviewed Phase 3C sidecar.
 * This validator does not resolve context or expose new Pilot evidence.
 */
final class SemanticSidecarValidator
{
    private const EXPECTED_COUNTS = [
        'different_outcomes_by_context' => 62,
        'context_independent_in_supported_profile' => 55,
        'excluded' => 1,
        'unresolved' => 0,
    ];

    private const ALLOWED_CLASSES = [
        'different_outcomes_by_context',
        'context_independent_in_supported_profile',
        'excluded',
        'unresolved',
    ];

    public function __construct(private readonly array $paths = []) {}

    /** Validate the sidecar against the already integrity-checked base snapshot. */
    public function validate(KnowledgeSnapshot $snapshot): array
    {
        $sidecarPath = $this->paths['sidecar'] ?? base_path('storage/app/ai-knowledge/tajweed-semantic-sidecar-v1.json');
        $indexPath = $this->paths['semantic_index'] ?? base_path('../reports/phase-3b-semantic-review-index.md');
        $errors = [];
        $result = ['valid' => false, 'status' => 'invalid', 'path' => $sidecarPath, 'record_count' => 0, 'class_counts' => [], 'sha256' => null, 'records' => [], 'errors' => &$errors];

        $base = $snapshot->validate();
        $data = $snapshot->retrievalData();
        if (! ($base['valid'] ?? false) || ! is_array($data)) {
            $errors[] = ['code' => 'base_snapshot_unavailable', 'message' => 'Semantic validation requires a valid, integrity-pinned base knowledge snapshot.'];

            return $result;
        }
        if (! is_file($sidecarPath) || ! is_readable($sidecarPath)) {
            $errors[] = ['code' => 'sidecar_missing', 'message' => 'Semantic sidecar is missing or unreadable.'];

            return $result;
        }
        $bytes = file_get_contents($sidecarPath);
        if (! is_string($bytes) || ! mb_check_encoding($bytes, 'UTF-8')) {
            $errors[] = ['code' => 'sidecar_read_or_encoding_failure', 'message' => 'Semantic sidecar could not be read as valid UTF-8.'];

            return $result;
        }
        $result['sha256'] = hash('sha256', $bytes);

        try {
            $decoded = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $errors[] = ['code' => 'sidecar_invalid_json', 'message' => $exception->getMessage()];

            return $result;
        }
        if (! is_array($decoded) || ($decoded['sidecar_version'] ?? null) !== '1.0.0'
            || ($decoded['contract_version'] ?? null) !== 'phase3c-semantic-sidecar-v1') {
            $errors[] = ['code' => 'sidecar_contract_invalid', 'message' => 'Sidecar root or contract version is not supported.'];

            return $result;
        }

        $sourceSnapshot = $decoded['source_snapshot'] ?? null;
        $expectedSources = [
            'tanzil_sha256' => 'quran',
            'pilot_json_sha256' => 'pilot',
            'rule_catalog_sha256' => 'catalog',
            'rule_catalog_schema_sha256' => 'schema',
            'checksums_file_sha256' => 'checksums',
        ];
        if (! is_array($sourceSnapshot)) {
            $errors[] = ['code' => 'source_snapshot_invalid', 'message' => 'Sidecar source_snapshot is missing.'];
        } else {
            foreach ($expectedSources as $sidecarKey => $snapshotKey) {
                $actual = $base['sources'][$snapshotKey]['sha256'] ?? null;
                if (! is_string($sourceSnapshot[$sidecarKey] ?? null) || ! is_string($actual)
                    || ! hash_equals($actual, $sourceSnapshot[$sidecarKey])) {
                    $errors[] = ['code' => 'source_hash_mismatch', 'source' => $snapshotKey, 'message' => 'Sidecar source hash does not match the validated base snapshot.'];
                }
            }
            if (($sourceSnapshot['snapshot_identity'] ?? null) !== $data['identity']) {
                $errors[] = ['code' => 'snapshot_identity_mismatch', 'message' => 'Sidecar is not bound to the current ordered source snapshot.'];
            }
            if (! is_file($indexPath) || ! is_readable($indexPath)
                || ! is_string($sourceSnapshot['phase3b_semantic_index_sha256'] ?? null)
                || ! hash_equals((string) ($sourceSnapshot['phase3b_semantic_index_sha256'] ?? ''), (string) hash_file('sha256', $indexPath))) {
                $errors[] = ['code' => 'decision_source_hash_mismatch', 'message' => 'The Phase 3B semantic decision source is missing or its SHA-256 differs from the sidecar.'];
            }
        }
        $approvedIndex = is_file($indexPath) && is_readable($indexPath)
            ? self::readFinalSemanticIndex($indexPath)
            : null;
        if (! is_array($approvedIndex) || count($approvedIndex) !== 118) {
            $errors[] = ['code' => 'decision_index_invalid', 'message' => 'The final Phase 3B semantic index could not be read as a complete 118-record mapping.'];
        }

        if (($decoded['reading_profile']['riwayah'] ?? null) !== 'Hafs an Asim'
            || ($decoded['reading_profile']['tariq'] ?? null) !== 'Al-Shatibiyyah') {
            $errors[] = ['code' => 'reading_profile_mismatch', 'message' => 'Sidecar reading profile is not the approved Hafs / Al-Shatibiyyah profile.'];
        }

        $records = $decoded['records'] ?? null;
        if (! is_array($records) || ($decoded['record_count'] ?? null) !== 118) {
            $errors[] = ['code' => 'records_root_invalid', 'message' => 'Sidecar records must be a map containing exactly 118 candidates.'];

            return $result;
        }
        $recordKeys = self::recordsKeysFromJson($bytes);
        if ($recordKeys === null || count($recordKeys) !== count(array_unique($recordKeys, SORT_STRING))) {
            $errors[] = ['code' => 'duplicate_record_key', 'message' => 'Sidecar contains duplicate or uninspectable opaque Candidate ID keys.'];
        }

        $candidateRecords = $data['candidates'];
        $ruleRecords = $data['rules'];
        $expectedIds = array_fill_keys(array_keys($candidateRecords), true);
        $observedIds = [];
        $classCounts = array_fill_keys(self::ALLOWED_CLASSES, 0);
        foreach ($records as $id => $record) {
            if (! is_string($id) || ! isset($expectedIds[$id])) {
                $errors[] = ['code' => 'unknown_candidate_id', 'candidate_id' => (string) $id, 'message' => 'Sidecar contains a Candidate ID absent from the validated Pilot snapshot.'];

                continue;
            }
            if (isset($observedIds[$id])) {
                $errors[] = ['code' => 'duplicate_candidate_id', 'candidate_id' => $id, 'message' => 'Candidate ID occurs more than once in the sidecar.'];

                continue;
            }
            $observedIds[$id] = true;
            if (! is_array($record) || ($record['candidate_id'] ?? null) !== $id) {
                $errors[] = ['code' => 'record_identity_mismatch', 'candidate_id' => $id, 'message' => 'Record key and embedded Candidate ID do not match.'];

                continue;
            }
            $class = $record['semantic_class'] ?? null;
            if (! is_string($class) || ! in_array($class, self::ALLOWED_CLASSES, true)) {
                $errors[] = ['code' => 'semantic_class_invalid', 'candidate_id' => $id, 'message' => 'Candidate has a missing or unsupported semantic class.'];

                continue;
            }
            $classCounts[$class]++;
            if (is_array($approvedIndex)
                && (($approvedIndex[$id]['semantic_class'] ?? null) !== $class
                    || ($approvedIndex[$id]['statement'] ?? null) !== ($record['decision_provenance']['source_statement_verbatim'] ?? null))) {
                $errors[] = ['code' => 'decision_index_mismatch', 'candidate_id' => $id, 'message' => 'Sidecar classification or verbatim basis differs from the authoritative final Phase 3B index.'];
            }

            $candidate = $candidateRecords[$id];
            $anchor = $record['text_anchors'] ?? null;
            $reference = ($candidate['surah_number'] ?? 0).':'.($candidate['ayah_number'] ?? 0);
            $verse = $data['verses'][$reference]['text_uthmani'] ?? null;
            if (! is_array($anchor) || ! is_string($verse) || ($anchor['ayah_text_uthmani'] ?? null) !== $verse
                || ($anchor['surah_number'] ?? null) !== ($candidate['surah_number'] ?? null)
                || ($anchor['ayah_number'] ?? null) !== ($candidate['ayah_number'] ?? null)) {
                $errors[] = ['code' => 'ayah_anchor_mismatch', 'candidate_id' => $id, 'message' => 'Sidecar ayah anchor does not exactly match the verified Tanzil verse.'];

                continue;
            }
            $span = $candidate['span'] ?? [];
            $start = $span['start_code_point'] ?? null;
            $end = $span['end_code_point'] ?? null;
            $target = $candidate['target_text'] ?? null;
            if (! is_int($start) || ! is_int($end) || ! is_string($target) || $start < 0 || $end < $start
                || $end > mb_strlen($verse, 'UTF-8') || KnowledgeSnapshot::sliceCodePoints($verse, $start, $end) !== $target
                || ($anchor['target_span'] ?? null) !== [$start, $end]
                || ($anchor['target_text'] ?? null) !== $target
                || ($anchor['target_span_indexing'] ?? null) !== 'zero_based_unicode_code_points_end_exclusive') {
                $errors[] = ['code' => 'target_anchor_mismatch', 'candidate_id' => $id, 'message' => 'Target anchor is not an exact zero-based, end-exclusive Unicode code-point slice of Tanzil.'];

                continue;
            }
            if (($anchor['word_text'] ?? null) !== ($candidate['word_text'] ?? null)
                || ! self::wordAnchorsMatch($verse, $candidate, $anchor)) {
                $errors[] = ['code' => 'word_anchor_mismatch', 'candidate_id' => $id, 'message' => 'Word anchor does not identify the exact Pilot word at the candidate target position.'];

                continue;
            }

            $original = $record['original_rule_applicability'] ?? null;
            $ruleId = $candidate['rule_id'] ?? null;
            $catalogRule = is_string($ruleId) ? ($ruleRecords[$ruleId] ?? null) : null;
            if (! is_array($original) || ! is_array($catalogRule)
                || ($original['catalog_rule_id'] ?? null) !== $ruleId
                || ($original['catalog_status'] ?? null) !== ($catalogRule['status'] ?? null)
                || ($original['candidate_reviewer_decision'] ?? '__missing') !== ($candidate['reviewer_decision'] ?? null)
                || ($original['candidate_review_status'] ?? null) !== ($candidate['review_status'] ?? null)) {
                $errors[] = ['code' => 'original_rule_mapping_mismatch', 'candidate_id' => $id, 'message' => 'Original candidate decision, status, or catalog rule mapping differs from the validated sources.'];
            }
            $eligible = ($candidate['reviewer_decision'] ?? null) === 'suitable' && ($catalogRule['status'] ?? null) === 'stable';
            if (($original['potentially_eligible'] ?? null) !== $eligible) {
                $errors[] = ['code' => 'eligibility_mismatch', 'candidate_id' => $id, 'message' => 'Sidecar eligibility does not match the existing Pilot decision and stable catalog status.'];
            }
            if (($class === 'excluded') !== ! $eligible) {
                $errors[] = ['code' => 'excluded_state_mismatch', 'candidate_id' => $id, 'message' => 'Excluded semantic class must match the existing ineligible source record.'];
            }

            $requiredContext = $record['required_context'] ?? null;
            $requiredKind = $requiredContext['kind'] ?? null;
            $contextValid = match ($class) {
                'context_independent_in_supported_profile' => $requiredKind === 'none_within_supported_reading_profile',
                'excluded' => $requiredKind === 'none_excluded',
                'different_outcomes_by_context' => in_array($requiredKind, ['as_documented_in_owner_review', 'recorded_word_boundary'], true)
                    && ($requiredKind !== 'recorded_word_boundary' || ($requiredContext['modes'] ?? null) === ['wasl', 'waqf', 'unknown']),
                'unresolved' => $requiredKind !== null,
                default => false,
            };
            if (! $contextValid) {
                $errors[] = ['code' => 'required_context_invalid', 'candidate_id' => $id, 'message' => 'Required context does not match the approved semantic class contract.'];
            }

            $outcomes = $record['approved_contextual_outcomes'] ?? null;
            if (! is_array($outcomes) || ($class === 'excluded' && $outcomes !== [])) {
                $errors[] = ['code' => 'outcome_structure_invalid', 'candidate_id' => $id, 'message' => 'Outcomes are missing or an excluded record has approved outcomes.'];
            } else {
                foreach ($outcomes as $outcome) {
                    if (! is_array($outcome) || ($outcome['approval_status'] ?? null) !== 'owner_approved'
                        || ! is_string($outcome['context'] ?? null) || ! is_string($outcome['result'] ?? null)
                        || (! is_string($outcome['original_rule_applicability'] ?? null)
                            && ! in_array($outcome['result'] ?? null, ['verbatim_owner_approved_contextual_outcome', 'original_rule_applies'], true))) {
                        $errors[] = ['code' => 'unapproved_outcome', 'candidate_id' => $id, 'message' => 'Sidecar contains a result without owner approval provenance.'];

                        continue;
                    }
                    $outcomeRuleId = $outcome['catalog_rule_id'] ?? null;
                    if ($outcomeRuleId !== null && (! isset($ruleRecords[$outcomeRuleId]) || ($ruleRecords[$outcomeRuleId]['status'] ?? null) !== 'stable')) {
                        $errors[] = ['code' => 'outcome_rule_ineligible', 'candidate_id' => $id, 'message' => 'Outcome maps to an unknown, disabled, or disputed catalog Rule ID.'];
                    }
                    if (isset($outcome['harakat']) && (! is_array($outcome['harakat']) || array_diff($outcome['harakat'], [2, 4, 5, 6]) !== [])) {
                        $errors[] = ['code' => 'harakat_invalid', 'candidate_id' => $id, 'message' => 'Outcome contains an unapproved or malformed harakat value.'];
                    }
                    if (isset($outcome['source_statement'])
                        && (! is_string($outcome['source_statement']) || $outcome['source_statement'] !== ($record['decision_provenance']['source_statement_verbatim'] ?? null))) {
                        $errors[] = ['code' => 'outcome_provenance_mismatch', 'candidate_id' => $id, 'message' => 'Outcome source statement differs from its owner-approved Phase 3B basis.'];
                    }
                    if (isset($outcome['separate_contextual_effect'])) {
                        $effect = $outcome['separate_contextual_effect'];
                        $effectRuleId = is_array($effect) ? ($effect['catalog_rule_id'] ?? null) : null;
                        if (! is_array($effect) || ($effect['result'] ?? null) !== 'madd_iwad'
                            || ($effect['harakat'] ?? null) !== [2]
                            || ($effect['relationship'] ?? null) !== 'separate_effect_not_replacement_of_original_candidate'
                            || ! is_string($effectRuleId) || ! isset($ruleRecords[$effectRuleId])
                            || ($ruleRecords[$effectRuleId]['status'] ?? null) !== 'stable') {
                            $errors[] = ['code' => 'separate_effect_invalid', 'candidate_id' => $id, 'message' => 'Separate contextual effect is malformed, merged with the original outcome, or maps to an ineligible rule.'];
                        }
                    }
                }
            }
            if (! in_array($record['unknown_context_behavior'] ?? null, [
                'return_documented_conditional_outcomes_or_require_clarification',
                'use_owner_approved_supported_profile_outcome',
                'never_return_as_eligible_evidence',
            ], true)) {
                $errors[] = ['code' => 'unknown_context_behavior_invalid', 'candidate_id' => $id, 'message' => 'Unknown-context behavior is missing or unsupported.'];
            }
            $provenance = $record['decision_provenance'] ?? null;
            if (! is_array($provenance) || ($provenance['decision'] ?? null) !== 'owner_approved_phase3b_semantic_classification'
                || ($provenance['source_sha256'] ?? null) !== ($sourceSnapshot['phase3b_semantic_index_sha256'] ?? null)
                || ($provenance['external_scholarly_certification'] ?? null) !== false) {
                $errors[] = ['code' => 'decision_provenance_invalid', 'candidate_id' => $id, 'message' => 'Decision provenance is missing, mismatched, or claims external scholarly certification.'];
            }
        }

        foreach (array_keys($expectedIds) as $id) {
            if (! isset($observedIds[$id])) {
                $errors[] = ['code' => 'missing_candidate_id', 'candidate_id' => $id, 'message' => 'Candidate ID is missing from the semantic sidecar.'];
            }
        }
        if (count($records) !== 118 || ($decoded['record_count'] ?? null) !== count($records)) {
            $errors[] = ['code' => 'record_count_mismatch', 'message' => 'Sidecar record count does not equal the complete 118-candidate snapshot.'];
        }
        foreach (self::EXPECTED_COUNTS as $class => $expectedCount) {
            if (($classCounts[$class] ?? 0) !== $expectedCount || (($decoded['class_counts'][$class] ?? null) !== $expectedCount)) {
                $errors[] = ['code' => 'class_count_mismatch', 'semantic_class' => $class, 'message' => 'Semantic class distribution differs from the approved Phase 3B final index.'];
            }
        }

        $result['record_count'] = count($records);
        $result['class_counts'] = $classCounts;
        $result['valid'] = $errors === [];
        $result['status'] = $result['valid'] ? 'valid' : 'invalid';
        if ($result['valid']) {
            $result['records'] = $records;
        }

        return $result;
    }

    private static function wordAnchorsMatch(string $verse, array $candidate, array $anchor): bool
    {
        $candidateSpan = $candidate['span'] ?? [];
        $candidateStart = $candidateSpan['start_code_point'] ?? null;
        $candidateEnd = $candidateSpan['end_code_point'] ?? null;
        $wordSpan = $anchor['word_span'] ?? null;
        if (! is_int($candidateStart) || ! is_int($candidateEnd) || ! is_array($wordSpan) || count($wordSpan) !== 2) {
            return false;
        }
        preg_match_all('/\S+/u', $verse, $matches, PREG_OFFSET_CAPTURE);
        $tokens = [];
        foreach ($matches[0] as [$token, $byteOffset]) {
            $start = mb_strlen(substr($verse, 0, $byteOffset), 'UTF-8');
            $end = $start + mb_strlen($token, 'UTF-8');
            $tokens[] = ['text' => $token, 'span' => [$start, $end]];
        }
        $primaryIndex = null;
        $overlapping = [];
        foreach ($tokens as $index => $token) {
            [$start, $end] = $token['span'];
            if ($start <= $candidateStart && $candidateStart < $end) {
                $primaryIndex = $index;
                if ($token['text'] !== ($candidate['word_text'] ?? null) || $wordSpan !== $token['span']) {
                    return false;
                }
            }
            if ($start < $candidateEnd && $end > $candidateStart) {
                $overlapping[] = $token;
            }
        }
        if ($primaryIndex === null || ($anchor['previous_word_text'] ?? null) !== ($tokens[$primaryIndex - 1]['text'] ?? null)
            || ($anchor['next_word_text'] ?? null) !== ($tokens[$primaryIndex + 1]['text'] ?? null)) {
            return false;
        }
        $expectedOverlapping = array_map(static fn (array $token): array => ['text' => $token['text'], 'span' => $token['span']], $overlapping);
        $boundary = $anchor['word_boundary'] ?? null;
        if (($anchor['words_overlapping_target'] ?? null) !== $expectedOverlapping || ! is_array($boundary)
            || ($boundary['crosses_word_boundary'] ?? null) !== (count($overlapping) > 1)
            || ($boundary['crosses_ayah_boundary'] ?? null) !== false) {
            return false;
        }

        return true;
    }

    /** Read only the final mapping table; earlier historical mappings are superseded. */
    private static function readFinalSemanticIndex(string $path): ?array
    {
        $markdown = file_get_contents($path);
        if (! is_string($markdown)) {
            return null;
        }
        $header = '| Candidate ID | Semantic Class | Basis / context note |';
        $start = strrpos($markdown, $header);
        if ($start === false) {
            return null;
        }
        $tail = substr($markdown, $start + strlen($header));
        $rows = [];
        foreach (preg_split('/\r\n|\n|\r/', $tail) as $line) {
            if (! preg_match('/^\|\s*`([^`]+)`\s*\|\s*`(different_outcomes_by_context|context_independent_in_supported_profile|excluded|unresolved)`\s*\|\s*(.*?)\s*\|\s*$/u', $line, $matches)) {
                continue;
            }
            $id = trim($matches[1]);
            if (isset($rows[$id])) {
                return null;
            }
            $rows[$id] = ['semantic_class' => $matches[2], 'statement' => trim($matches[3])];
        }

        return $rows;
    }

    /** Return property keys directly inside the JSON records object, preserving duplicate keys. */
    private static function recordsKeysFromJson(string $json): ?array
    {
        if (! preg_match('/"records"\s*:\s*\{/u', $json, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $position = $match[0][1] + strlen($match[0][0]);
        $length = strlen($json);
        $depth = 1;
        $inString = false;
        $escaped = false;
        $stringStart = null;
        $keys = [];
        $expectKey = true;
        for (; $position < $length && $depth > 0; $position++) {
            $char = $json[$position];
            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                    if ($depth === 1 && $expectKey) {
                        $raw = substr($json, (int) $stringStart, $position - (int) $stringStart + 1);
                        try {
                            $keys[] = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                        } catch (JsonException) {
                            return null;
                        }
                        $expectKey = false;
                    }
                    $stringStart = null;
                }

                continue;
            }
            if ($char === '"') {
                $inString = true;
                if ($depth === 1 && $expectKey) {
                    $stringStart = $position;
                }
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif ($char === '}' || $char === ']') {
                $depth--;
            } elseif ($depth === 1 && $char === ',') {
                $expectKey = true;
            } elseif ($depth === 1 && $char === ':') {
                $expectKey = false;
            }
        }

        return $depth === 0 ? $keys : null;
    }
}
