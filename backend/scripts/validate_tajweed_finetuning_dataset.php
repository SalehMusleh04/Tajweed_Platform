<?php

declare(strict_types=1);

/** Validate local preliminary SFT JSONL, provenance, and leakage constraints. */
$repo = dirname(__DIR__, 2);
$dir = $repo.'/reports/fine-tuning';
$failures = [];
$manifestPath = $dir.'/dataset-manifest.json';
if (! is_file($manifestPath)) {
    fwrite(STDERR, "FAIL: dataset-manifest.json is missing.\n");
    exit(1);
}
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
$catalog = json_decode((string) file_get_contents($repo.'/backend/storage/app/ai-knowledge/quran-ws/tajweed-rules-v0.4.3.json'), true, 512, JSON_THROW_ON_ERROR);
$pilot = json_decode((string) file_get_contents($repo.'/reports/pilot-tajweed-review.json'), true, 512, JSON_THROW_ON_ERROR);
$sidecar = json_decode((string) file_get_contents($repo.'/backend/storage/app/ai-knowledge/tajweed-semantic-sidecar-v1.json'), true, 512, JSON_THROW_ON_ERROR);
$quranVerses = [];
foreach (file($repo.'/backend/storage/app/ai-knowledge/quran-uthmani.txt', FILE_IGNORE_NEW_LINES) ?: [] as $quranLine) {
    if ($quranLine === '' || str_starts_with($quranLine, '#')) {
        continue;
    }
    $quranParts = explode('|', $quranLine, 3);
    if (count($quranParts) === 3) {
        $quranVerses[$quranParts[0].':'.$quranParts[1]] = $quranParts[2];
    }
}
$pilotCandidates = [];
foreach ($pilot['groups'] ?? [] as $group) {
    foreach ($group['ayahs'] ?? [] as $ayah) {
        foreach ($ayah['candidates'] ?? [] as $candidate) {
            if (is_array($candidate) && is_string($candidate['candidate_id'] ?? null)) {
                $pilotCandidates[$candidate['candidate_id']] = $candidate;
            }
        }
    }
}
$rules = [];
foreach ($catalog['rules'] ?? [] as $rule) {
    if (is_array($rule) && is_string($rule['id'] ?? null)) {
        $rules[$rule['id']] = $rule;
    }
}
$unresolved = array_fill_keys($manifest['unresolved_rule_ids'] ?? [], true);
$splitRows = [];
$traceRows = [];
$groupSplits = [];
$ruleSplits = [];
$positionSplits = [];
$evaluationTracks = [];
$pilotPromptTemplateSplits = [];
$questions = [];
$questionRows = [];
$requestRows = [];
$total = 0;
foreach (['train', 'validation', 'test'] as $split) {
    $path = $dir.'/'.$split.'.jsonl';
    if (! is_file($path)) {
        $failures[] = "missing {$split}.jsonl";
        continue;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
    $splitRows[$split] = count($lines);
    foreach ($lines as $index => $line) {
        try {
            $row = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $failures[] = "{$split} row {$index}: malformed JSON";
            continue;
        }
        if (! is_array($row) || array_diff(array_keys($row), ['messages']) !== [] || ! is_array($row['messages'] ?? null) || count($row['messages']) !== 3) {
            $failures[] = "{$split} row {$index}: expected a three-message SFT row";
            continue;
        }
        $expectedRoles = ['system', 'user', 'assistant'];
        foreach ($row['messages'] as $messageIndex => $message) {
            if (! is_array($message) || ($message['role'] ?? null) !== $expectedRoles[$messageIndex] || ! is_string($message['content'] ?? null)) {
                $failures[] = "{$split} row {$index}: invalid message role/content";
            }
            if (is_string($message['content'] ?? null) && str_contains($message['content'], "\u{FFFD}")) {
                $failures[] = "{$split} row {$index}: Unicode replacement character found";
            }
        }
        $request = json_decode($row['messages'][1]['content'] ?? '', true, 64, JSON_THROW_ON_ERROR);
        $draft = json_decode($row['messages'][2]['content'] ?? '', true, 64, JSON_THROW_ON_ERROR);
        if (($request['schema_version'] ?? null) !== 'ollama-request-v1' || ! is_string($request['question'] ?? null) || trim($request['question']) === '') {
            $failures[] = "{$split} row {$index}: invalid request envelope";
        }
        if (($request['locale'] ?? null) === 'ar' && preg_match('/\p{Arabic}/u', (string) ($request['question'] ?? '')) !== 1) {
            $failures[] = "{$split} row {$index}: Arabic locale request has no Arabic script";
        }
        $questionRows[$split][$index] = (string) ($request['question'] ?? '');
        $requestRows[$split][$index] = $request;
        if (($draft['schema_version'] ?? null) !== 'assistant-draft-v1'
            || ! in_array($draft['status'] ?? null, ['answered', 'clarification_needed', 'unsupported', 'partial'], true)
            || ! in_array($draft['intent'] ?? null, ['general_tajweed', 'verse_or_word_question', 'rule_explanation', 'quran_lookup', 'wasl_waqf', 'follow_up', 'platform_usage', 'ambiguous', 'unsupported', 'out_of_scope'], true)
            || ! in_array($draft['locale'] ?? null, ['ar', 'en'], true)
            || ! is_array($draft['segments'] ?? null) || ! is_array($draft['limitations'] ?? null)
            || ! is_array($draft['understanding'] ?? null)) {
            $failures[] = "{$split} row {$index}: draft contract invalid";
        }
        $allowed = array_column($request['allowlisted_evidence'] ?? [], 'evidence_id');
        foreach ($draft['segments'] ?? [] as $segment) {
            if (! is_array($segment) || ($segment['kind'] ?? null) !== 'explanation' || ! is_array($segment['evidence_ids'] ?? null)) {
                $failures[] = "{$split} row {$index}: invalid segment";
                continue;
            }
            foreach ($segment['evidence_ids'] as $evidenceId) {
                if (! is_string($evidenceId) || ! in_array($evidenceId, $allowed, true)) {
                    $failures[] = "{$split} row {$index}: segment cites absent evidence";
                }
            }
        }
        $normalized = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $request['question']) ?? $request['question'], 'UTF-8');
        if (isset($questions[$normalized])) {
            $failures[] = "duplicate normalized question across rows {$questions[$normalized]} and {$split}:{$index}";
        }
        $questions[$normalized] = $split.':'.$index;
        $total++;
    }
}
$tracePath = $dir.'/source-traceability.jsonl';
foreach (file($tracePath, FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $trace = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        $failures[] = "trace row {$lineIndex}: malformed JSON";
        continue;
    }
    $split = $trace['split'] ?? '';
    $rowIndex = $trace['row_index'] ?? -1;
    if (! in_array($split, ['train', 'validation', 'test'], true) || ! is_int($rowIndex) || $rowIndex < 0 || $rowIndex >= ($splitRows[$split] ?? 0)) {
        $failures[] = "trace row {$lineIndex}: split/row index out of range";
    } else {
        $expectedId = 'ft1-'.substr(hash('sha256', ($trace['group_id'] ?? '').'|'.($trace['variant_id'] ?? '').'|'.($questionRows[$split][$rowIndex] ?? '')), 0, 16);
        if (($trace['example_id'] ?? null) !== $expectedId) {
            $failures[] = "trace row {$lineIndex}: source-to-example identity mismatch";
        }
    }
    if (isset($groupSplits[$trace['group_id']]) && $groupSplits[$trace['group_id']] !== $split) {
        $failures[] = "group leakage for {$trace['group_id']}";
    }
    $groupSplits[$trace['group_id']] = $split;
    foreach ($trace['rule_ids'] ?? [] as $ruleId) {
        if (! isset($rules[$ruleId])) {
            $failures[] = "trace references unknown rule {$ruleId}";
            continue;
        }
        if (in_array($trace['example_type'] ?? '', ['catalog_condition', 'unresolved_rule_abstention'], true)
            && isset($ruleSplits[$ruleId]) && $ruleSplits[$ruleId] !== $split) {
            $failures[] = "catalog family leakage for {$ruleId}";
        }
        if (in_array($trace['example_type'] ?? '', ['catalog_condition', 'unresolved_rule_abstention'], true)) {
            $ruleSplits[$ruleId] = $split;
        }
        if (isset($unresolved[$ruleId]) && (($trace['status'] ?? null) === 'answered' || ($trace['example_type'] ?? '') !== 'unresolved_rule_abstention')) {
            $failures[] = "unresolved rule {$ruleId} is not a pure abstention";
        }
        if (($trace['example_type'] ?? '') === 'catalog_condition' && (($rules[$ruleId]['status'] ?? null) !== 'stable' || isset($unresolved[$ruleId]))) {
            $failures[] = "non-approved catalog rule used as positive: {$ruleId}";
        }
    }
    if (in_array('112:4:madd-tabee-kalimi.2:22:3', $trace['candidate_ids'] ?? [], true)) {
        $failures[] = 'excluded كُفُوًا candidate appears in examples';
    }
    $isPilot = ($trace['example_type'] ?? '') === 'pilot_owner_decision';
    if ($isPilot) {
        $expectedTemplate = match ($split) {
            'train' => 'pilot_direct_target_v1',
            'validation' => 'pilot_rephrase_reference_v1',
            default => 'pilot_reading_question_v1',
        };
        if (($trace['prompt_template_id'] ?? null) !== $expectedTemplate) {
            $failures[] = "Pilot prompt template is not split-specific for {$trace['example_id']}";
        }
        if (isset($pilotPromptTemplateSplits[$trace['prompt_template_id']]) && $pilotPromptTemplateSplits[$trace['prompt_template_id']] !== $split) {
            $failures[] = 'Pilot prompt template leakage across splits';
        }
        $pilotPromptTemplateSplits[$trace['prompt_template_id']] = $split;
        if (($trace['evaluation_track'] ?? null) === 'unseen_rule_family' && $split === 'train') {
            $failures[] = 'unseen rule-family evidence leaked into training';
        }
        if (($trace['evaluation_track'] ?? null) === 'unseen_position_known_family' && $split === 'train') {
            $failures[] = 'unseen-position evaluation row leaked into training';
        }
        if (($trace['human_review_state'] ?? null) !== 'review_status_preserved_pending_review; owner_decision_suitable; not_external_certification') {
            $failures[] = 'Pilot provenance state changed or is missing';
        }
        foreach ($trace['candidate_ids'] ?? [] as $candidateId) {
            $candidate = $pilotCandidates[$candidateId] ?? null;
            $side = $sidecar['records'][$candidateId] ?? null;
            if (! is_array($candidate) || ($candidate['reviewer_decision'] ?? null) !== 'suitable'
                || ! is_array($side) || ($side['original_rule_applicability']['candidate_review_status'] ?? null) !== ($candidate['review_status'] ?? null)) {
                $failures[] = "Pilot candidate provenance/decision mismatch for {$candidateId}";
                continue;
            }
            if (in_array($candidateId, $manifest['excluded_candidate_ids'] ?? [], true)) {
                $failures[] = "excluded Pilot candidate {$candidateId} appears in positive rows";
            }
            $span = $candidate['span'] ?? [];
            $key = ($side['text_anchors']['surah_number'] ?? 0).':'.($side['text_anchors']['ayah_number'] ?? 0);
            $verse = $quranVerses[$key] ?? null;
            if (! is_string($verse) || ($side['text_anchors']['ayah_text_uthmani'] ?? null) !== $verse
                || ($side['text_anchors']['target_text'] ?? null) !== ($candidate['target_text'] ?? null)
                || ($side['text_anchors']['target_span'] ?? null) !== [(int) ($span['start_code_point'] ?? -1), (int) ($span['end_code_point'] ?? -1)]
                || ($side['reading_profile']['riwayah'] ?? null) !== 'Hafs an Asim'
                || ($side['reading_profile']['tariq'] ?? null) !== 'Al-Shatibiyyah'
                || mb_substr($verse, (int) ($span['start_code_point'] ?? -1), (int) ($span['end_code_point'] ?? -1) - (int) ($span['start_code_point'] ?? -1), 'UTF-8') !== ($candidate['target_text'] ?? null)) {
                $failures[] = "Pilot exact source span failed for {$candidateId}";
            }
        }
        $pilotRequest = $requestRows[$split][$rowIndex] ?? [];
        $pilotEvidence = array_values(array_filter($pilotRequest['allowlisted_evidence'] ?? [], static fn ($item): bool => is_array($item) && ($item['kind'] ?? null) === 'owner_approved_pilot_context_outcome'));
        if ($pilotEvidence === []) {
            $failures[] = "Pilot example {$trace['example_id']} has no explicit owner-approved evidence";
        }
        foreach ($pilotEvidence as $item) {
            $candidateId = (string) ($item['candidate_id'] ?? '');
            $candidate = $pilotCandidates[$candidateId] ?? null;
            $side = $sidecar['records'][$candidateId] ?? null;
            if (! is_array($candidate) || ! is_array($side)
                || ($item['approval_status'] ?? null) !== 'owner_approved'
                || ($item['reviewer_decision'] ?? null) !== 'suitable'
                || ($item['review_status'] ?? null) !== ($candidate['review_status'] ?? null)
                || ($item['external_scholarly_certification'] ?? true) !== false
                || ($item['target_text'] ?? null) !== ($candidate['target_text'] ?? null)
                || ($item['span'] ?? null) !== ($candidate['span'] ?? null)) {
                $failures[] = "Pilot evidence provenance fields invalid for {$candidateId}";
                continue;
            }
            $mappedRule = $item['rule_id'] ?? null;
            if ($mappedRule === null) {
                if (($item['result'] ?? null) !== 'no_silah' || ($item['context'] ?? null) !== 'waqf_on_pronoun_haa') {
                    $failures[] = "null Rule ID is not the approved waqf no_silah case for {$candidateId}";
                }
            } elseif (! isset($rules[$mappedRule]) || ($rules[$mappedRule]['status'] ?? null) !== 'stable' || isset($unresolved[$mappedRule])) {
                $failures[] = "Pilot evidence references a disabled/disputed/unresolved rule {$mappedRule}";
            }
            $matchesApprovedOutcome = false;
            foreach ($side['approved_contextual_outcomes'] ?? [] as $outcome) {
                if (is_array($outcome) && ($outcome['approval_status'] ?? null) === 'owner_approved'
                    && ($outcome['context'] ?? null) === ($item['context'] ?? null)
                    && ($outcome['result'] ?? null) === ($item['result'] ?? null)
                    && ($outcome['catalog_rule_id'] ?? null) === $mappedRule
                    && array_values(array_filter($outcome['harakat'] ?? [], 'is_int')) === ($item['harakat'] ?? [])) {
                    $matchesApprovedOutcome = true;
                    break;
                }
            }
            if (! $matchesApprovedOutcome) {
                $failures[] = "Pilot evidence does not match an owner-approved Sidecar outcome for {$candidateId}";
            }
        }
        $evaluationTracks[$trace['evaluation_track'] ?? 'missing'] = ($evaluationTracks[$trace['evaluation_track'] ?? 'missing'] ?? 0) + 1;
    } elseif (($trace['candidate_ids'] ?? []) !== [] || array_filter($trace['source_ids'] ?? [], static fn (string $source): bool => str_starts_with($source, 'pilot:') || str_starts_with($source, 'sidecar:')) !== []) {
        $failures[] = 'Pilot/Sidecar sources appear on a non-Pilot trace row';
    }
    foreach ($trace['position_ids'] ?? [] as $positionId) {
        if (isset($positionSplits[$positionId]) && $positionSplits[$positionId] !== $split) {
            $failures[] = "position leakage for {$positionId}";
        }
        $positionSplits[$positionId] = $split;
    }
    $traceRows[] = $trace;
}
if (count($traceRows) !== $total) {
    $failures[] = 'trace row count does not match SFT row count';
}
$trainingFamilies = [];
foreach ($traceRows as $trace) {
    if (($trace['split'] ?? null) === 'train' && in_array($trace['example_type'] ?? '', ['catalog_condition', 'unresolved_rule_abstention'], true)) {
        foreach ($trace['rule_ids'] ?? [] as $ruleId) {
            if (isset($rules[$ruleId]['hukum'])) {
                $trainingFamilies[$rules[$ruleId]['hukum']] = true;
            }
        }
    }
}
foreach ($traceRows as $trace) {
    if (($trace['example_type'] ?? null) !== 'pilot_owner_decision') {
        continue;
    }
    $familySeenInTraining = array_map(static fn (string $family): bool => isset($trainingFamilies[$family]), $trace['rule_family_ids'] ?? []);
    if (($trace['evaluation_track'] ?? null) === 'unseen_rule_family' && ! in_array(false, $familySeenInTraining, true)) {
        $failures[] = "unseen family track is not unseen in training for {$trace['example_id']}";
    }
    if (($trace['evaluation_track'] ?? null) === 'unseen_position_known_family' && in_array(false, $familySeenInTraining, true)) {
        $failures[] = "known-family position track uses a family absent from training for {$trace['example_id']}";
    }
    if (($trace['evaluation_track'] ?? null) === 'training' && in_array(false, $familySeenInTraining, true)) {
        $failures[] = "Pilot training row references a family not represented in catalog training for {$trace['example_id']}";
    }
}
$pilot = json_decode((string) file_get_contents($repo.'/reports/pilot-tajweed-review.json'), true, 512, JSON_THROW_ON_ERROR);
$expectedPilotIds = [];
foreach ($pilot['groups'] ?? [] as $group) {
    foreach ($group['ayahs'] ?? [] as $ayah) {
        foreach ($ayah['candidates'] ?? [] as $candidate) {
            if (($candidate['reviewer_decision'] ?? null) === 'suitable') {
                $expectedPilotIds[] = $candidate['candidate_id'];
            }
        }
    }
}
$queue = [];
foreach (file($dir.'/manual-review-queue.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $queue[] = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        $failures[] = "manual review queue row {$lineIndex}: malformed JSON";
    }
}
$accountedPilotIds = array_merge(
    array_map(static fn (array $item): string => (string) ($item['candidate_id'] ?? ''), array_filter($queue, static fn (array $item): bool => ($item['category'] ?? null) === 'pilot_provenance')),
    array_map(static fn (array $item): string => (string) ($item['candidate_id'] ?? ''), array_filter($queue, static fn (array $item): bool => ($item['category'] ?? null) === 'pilot_additional_check_failure'))
);
sort($expectedPilotIds);
sort($accountedPilotIds);
if ($expectedPilotIds !== $accountedPilotIds) {
    $failures[] = 'suitable Pilot candidates are not fully accounted as included or explicitly excluded';
}
$pilotIncluded = array_values(array_filter($queue, static fn (array $item): bool => ($item['category'] ?? null) === 'pilot_provenance'));
$pilotExcluded = array_values(array_filter($queue, static fn (array $item): bool => ($item['category'] ?? null) === 'pilot_additional_check_failure'));
if (count($pilotIncluded) !== 110 || count($pilotExcluded) !== 7) {
    $failures[] = 'Pilot additional-check counts must be 110 included and 7 excluded';
}
$expectedPilotExcludedIds = [
    '110:2:qalqalah-sughra.1:22:4',
    '110:3:raa-tarqeeq.2:38:2',
    '110:3:madd-silah-sughra.1:50:4',
    '111:2:madd-silah-sughra.1:26:3',
    '111:4:madd-silah-sughra.1:11:4',
    '111:5:qalqalah-sughra.1:15:extra',
    '112:4:madd-silah-sughra.1:16:2',
];
$actualPilotExcludedIds = array_values(array_map(static fn (array $item): string => (string) ($item['candidate_id'] ?? ''), $pilotExcluded));
sort($expectedPilotExcludedIds);
sort($actualPilotExcludedIds);
if ($expectedPilotExcludedIds !== $actualPilotExcludedIds) {
    $failures[] = 'the seven unresolved Pilot exclusions do not match the audited candidate set';
}
if (count($evaluationTracks) > 0 && (! isset($evaluationTracks['unseen_position_known_family']) || ! isset($evaluationTracks['unseen_rule_family']))) {
    $failures[] = 'Pilot evaluation must include both known-family unseen-position and unseen-family tracks';
}
$testTracks = $manifest['evaluation_tracks_by_split']['test'] ?? [];
if (! isset($testTracks['unseen_position_known_family']) || ! isset($testTracks['unseen_rule_family'])) {
    $failures[] = 'test split must independently contain both unseen-position known-family and unseen-family cases';
}
$unresolvedQueueCount = count(array_filter($queue, static fn (array $item): bool => ($item['category'] ?? null) === 'unresolved_rule'));
if ($unresolvedQueueCount !== 30) {
    $failures[] = 'manual review queue must preserve all 30 unresolved Rule IDs';
}
$zeroHit = array_values(array_filter($queue, static fn (array $item): bool => ($item['queue_id'] ?? null) === 'zero-hit-rules'));
if (count($zeroHit) !== 1 || (int) ($zeroHit[0]['count'] ?? 0) !== 52 || count($zeroHit[0]['rule_ids'] ?? []) !== 52) {
    $failures[] = 'manual review queue must preserve the 52 zero-hit rules as unconfirmed';
}
foreach (['quran', 'annotations', 'pilot', 'catalog', 'catalog_schema', 'checksums', 'sidecar'] as $source) {
    $path = match ($source) {
        'quran' => $repo.'/backend/storage/app/ai-knowledge/quran-uthmani.txt',
        'annotations' => $repo.'/backend/storage/app/ai-knowledge/quran-ws/tajweed-annotations-uthmani-hafs-v0.4.3.json',
        'pilot' => $repo.'/reports/pilot-tajweed-review.json',
        'catalog' => $repo.'/backend/storage/app/ai-knowledge/quran-ws/tajweed-rules-v0.4.3.json',
        'catalog_schema' => $repo.'/backend/storage/app/ai-knowledge/quran-ws/tajweed-rules.schema.json',
        'checksums' => $repo.'/backend/storage/app/ai-knowledge/quran-ws/SHA256SUMS.txt',
        'sidecar' => $repo.'/backend/storage/app/ai-knowledge/tajweed-semantic-sidecar-v1.json',
    };
    $expected = $manifest['source_fingerprints'][$source] ?? null;
    if (! is_string($expected) || hash_file('sha256', $path) !== $expected) {
        $failures[] = "source fingerprint mismatch: {$source}";
    }
}
foreach (file($dir.'/outside-pilot-review-queue.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
    try {
        $outside = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        if (($outside['status'] ?? null) !== 'needs_owner_and_tajweed_review' || ! array_key_exists('label', $outside) || $outside['label'] !== null || ($outside['training_eligible'] ?? true) !== false) {
            $failures[] = "outside-Pilot queue row {$index}: computed suggestion must remain unlabeled and ineligible";
        }
    } catch (Throwable) {
        $failures[] = "outside-Pilot queue row {$index}: malformed JSON";
    }
}
foreach (['train.jsonl', 'validation.jsonl', 'test.jsonl', 'source-traceability.jsonl', 'manual-review-queue.jsonl', 'outside-pilot-review-queue.jsonl'] as $file) {
    $expected = $manifest['output_hashes'][$file] ?? null;
    if (! is_string($expected) || hash_file('sha256', $dir.'/'.$file) !== $expected) {
        $failures[] = "output fingerprint mismatch: {$file} (rebuild manifest after validation changes)";
    }
}
$textbookIntegration = $manifest['textbook_integration'] ?? null;
if (! is_array($textbookIntegration) || ($textbookIntegration['pages_checked'] ?? null) !== 320
    || ($textbookIntegration['text_markers_extracted'] ?? null) !== 319
    || ($textbookIntegration['full_text_lines'] ?? null) !== 15242
    || ($textbookIntegration['full_text_characters'] ?? null) !== 1356221
    || ($textbookIntegration['normal_text_pages'] ?? null) !== 285
    || count($textbookIntegration['partial_text_pages'] ?? []) !== 7
    || count($textbookIntegration['sparse_text_pages'] ?? []) !== 23
    || count($textbookIntegration['ocr_corrupt_pages'] ?? []) !== 4
    || ($textbookIntegration['image_only_pages'] ?? null) !== [113]
    || ($textbookIntegration['unverified_presentation_glyph_runs'] ?? null) !== 6844
    || ($textbookIntegration['pages_with_unverified_presentation_glyphs'] ?? null) !== 234
    || ($textbookIntegration['visual_review_status'] ?? null) !== '35_exception_pages_rendered_and_visually_inspected; OCR unavailable; full example inventory incomplete'
    || ($textbookIntegration['textbook_derived_training_rows'] ?? null) !== 0
    || ($textbookIntegration['training_rights'] ?? null) !== 'not_cleared'
    || ($textbookIntegration['runtime_rules_changed'] ?? true) !== false
    || ($textbookIntegration['knowledge_sources_changed'] ?? true) !== false) {
    $failures[] = 'FT-1C manifest does not preserve page/extraction/rights/safety gates';
}
$textbookIndexPath = $dir.'/textbook-source-index.json';
if (! is_file($textbookIndexPath)) {
    $failures[] = 'FT-1C textbook-source-index.json is missing';
} else {
    try {
        $textbookIndex = json_decode((string) file_get_contents($textbookIndexPath), true, 128, JSON_THROW_ON_ERROR);
        if (($textbookIndex['page_count'] ?? null) !== 320 || ($textbookIndex['page_extraction']['positions_checked'] ?? null) !== 320
            || ($textbookIndex['page_extraction']['text_markers_extracted'] ?? null) !== 319
            || ($textbookIndex['page_extraction']['normal_text_pages'] ?? null) !== 285
            || ($textbookIndex['page_extraction']['image_only_pdf_pages'] ?? null) !== [113]
            || ($textbookIndex['training_use']['eligible_examples_added'] ?? null) !== 0) {
            $failures[] = 'FT-1C source index has an inconsistent page or training eligibility count';
        }
    } catch (Throwable) {
        $failures[] = 'FT-1C textbook-source-index.json is malformed';
    }
}
$mappingPath = $dir.'/textbook-rule-mapping.jsonl';
$pageAuditCount = 0;
foreach (file($dir.'/textbook-page-extraction-audit.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $pageAudit = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
        $expectedVisualPages = [1,4,9,10,12,46,66,77,104,106,113,114,115,117,122,128,129,150,151,152,165,166,187,196,197,198,212,213,214,247,248,278,279,293,294];
        $pageNumber = (int) ($pageAudit['pdf_page'] ?? 0);
        $visualExpected = in_array($pageNumber, $expectedVisualPages, true);
        if (! is_array($pageAudit) || ($pageAudit['record_type'] ?? null) !== 'page_extraction_audit'
            || ($pageAudit['training_eligible'] ?? true) !== false || ($pageAudit['exact_example_indexed'] ?? true) !== false
            || ($pageAudit['visual_reviewed'] ?? null) !== $visualExpected || ($pageAudit['source_text_copied'] ?? true) !== false
            || ($visualExpected && ! is_string($pageAudit['visual_review_status'] ?? null))
            || ($pageAudit['pdf_page'] ?? null) !== $pageAuditCount + 1) {
            $failures[] = "FT-1C page extraction audit row {$lineIndex}: invalid order or safety state";
        }
        $pageAuditCount++;
    } catch (Throwable) {
        $failures[] = "FT-1C page extraction audit row {$lineIndex}: malformed JSON";
    }
}
if ($pageAuditCount !== 320) {
    $failures[] = 'FT-1C page extraction audit must contain all 320 PDF positions';
}
$mappingRows = [];
foreach (file($mappingPath, FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $mapping = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
        if (! is_array($mapping) || ($mapping['training_eligible'] ?? true) !== false || ! is_array($mapping['catalog_rule_ids'] ?? null)) {
            $failures[] = "FT-1C mapping row {$lineIndex}: malformed or training-eligible row";
            continue;
        }
        foreach ($mapping['catalog_rule_ids'] as $ruleId => $state) {
            if (! isset($rules[$ruleId]) || ! is_array($state) || ($state['catalog_status'] ?? null) !== ($rules[$ruleId]['status'] ?? null)) {
                $failures[] = "FT-1C mapping row {$lineIndex}: Rule ID missing or catalog status mismatch for {$ruleId}";
            }
        }
        foreach ($mapping['related_catalog_rule_ids'] ?? [] as $ruleId => $state) {
            if (! isset($rules[$ruleId]) || ! is_array($state) || ($state['catalog_status'] ?? null) !== ($rules[$ruleId]['status'] ?? null)) {
                $failures[] = "FT-1C related mapping row {$lineIndex}: Rule ID missing or catalog status mismatch for {$ruleId}";
            }
        }
        $mappingRows[] = $mapping;
    } catch (Throwable) {
        $failures[] = "FT-1C mapping row {$lineIndex}: malformed JSON";
    }
}
if (count($mappingRows) !== 13) {
    $failures[] = 'FT-1C textbook-rule-mapping.jsonl must contain 13 topic crosswalk rows';
}
$exampleIndexPath = $dir.'/textbook-example-index.jsonl';
$exampleRows = [];
foreach (file($exampleIndexPath, FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $example = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
        if (! is_array($example) || ($example['training_eligible'] ?? true) !== false
            || ($example['candidate_quran_references'] ?? null) !== []
            || ($example['exact_example_transcription'] ?? null) !== 'not included in this index') {
            $failures[] = "FT-1C example index row {$lineIndex}: unverified/example text was promoted";
        }
        $exampleRows[] = $example;
    } catch (Throwable) {
        $failures[] = "FT-1C example index row {$lineIndex}: malformed JSON";
    }
}
if (count($exampleRows) !== 16) {
    $failures[] = 'FT-1C textbook-example-index.jsonl must preserve 16 indexed page-range groups';
}
$individualPath = $dir.'/textbook-individual-example-inventory.jsonl';
$individualRows = [];
foreach (file($individualPath, FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $example = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
        $source = $example['source'] ?? [];
        if (! is_array($example) || ! is_string($example['record_id'] ?? null)
            || ! is_array($source) || ! is_int($source['pdf_page'] ?? null) || ! in_array($source['pdf_page'], [59, 60], true)
            || ! is_int($source['printed_item'] ?? null) || ! is_string($example['book_phrase_visual_transcription_unvocalized'] ?? null)
            || ! is_string($example['rule_id'] ?? null) || ! isset($rules[$example['rule_id']])
            || ! is_array($example['quran_references'] ?? null) || ($example['training_eligible'] ?? true) !== false
            || ($example['tanzil_text_modified'] ?? true) !== false
            || ! in_array($example['tanzil_match'] ?? null, ['phrase_found_by_search_normalization_only', 'manual_visual_crosscheck_confirmed', 'not_found_exact_search_phrase'], true)) {
            $failures[] = "FT-1C individual example row {$lineIndex}: unverified item was promoted or malformed";
        }
        foreach ($example['quran_references'] ?? [] as $reference) {
            if (! is_array($reference) || ! is_int($reference['surah'] ?? null) || $reference['surah'] < 1 || $reference['surah'] > 114
                || ! is_int($reference['ayah'] ?? null) || $reference['ayah'] < 1) {
                $failures[] = "FT-1C individual example row {$lineIndex}: invalid local Tanzil reference";
            }
        }
        $individualRows[] = $example;
    } catch (Throwable) {
        $failures[] = "FT-1C individual example row {$lineIndex}: malformed JSON";
    }
}
if (count($individualRows) !== 12 || count(array_unique(array_column($individualRows, 'record_id'))) !== 12) {
    $failures[] = 'FT-1C individual example inventory must retain 12 unique provisional records';
}
$contextAuditPath = $dir.'/textbook-context-case-audit.jsonl';
$contextAuditRows = [];
foreach (file($contextAuditPath, FILE_IGNORE_NEW_LINES) ?: [] as $lineIndex => $line) {
    try {
        $contextAudit = json_decode($line, true, 128, JSON_THROW_ON_ERROR);
        if (! is_array($contextAudit) || ! is_string($contextAudit['candidate_id'] ?? null)
            || ($contextAudit['resolver_status'] ?? null) !== 'unresolved'
            || ($contextAudit['training_eligible'] ?? true) !== false
            || ! is_array($contextAudit['missing_evidence'] ?? null) || count($contextAudit['missing_evidence']) < 4) {
            $failures[] = "FT-1C contextual audit row {$lineIndex}: unresolved evidence was promoted or incomplete";
        }
        $contextAuditRows[] = $contextAudit;
    } catch (Throwable) {
        $failures[] = "FT-1C contextual audit row {$lineIndex}: malformed JSON";
    }
}
$expectedContextIds = [
    '108:3:raa-tafkheem.1:21', '109:6:izhar-shafawi-meem.1:4:1', '109:6:izhar-shafawi-meem.1:4:3',
    '110:1:raa-tafkheem.1:57:2', '113:1:tafkheem-rank-5-relative-jazari.1:68:4', '113:2:raa-tarqeeq.1:6:1',
    '113:2:tafkheem-rank-2-jazari.1:18:3', '113:3:raa-tarqeeq.1:8:1', '113:4:raa-tarqeeq.1:8:1',
    '113:5:raa-tarqeeq.1:8:1', '114:4:raa-tarqeeq.1:6', '114:5:raa-tarqeeq.1:28',
];
if (count($contextAuditRows) !== 12 || array_column($contextAuditRows, 'candidate_id') !== $expectedContextIds) {
    $failures[] = 'FT-1C contextual audit must cover the exact 12 Sidecar IDs in manifest order';
}
if (($textbookIntegration['individual_example_candidates'] ?? null) !== 12
    || ($textbookIntegration['individual_example_inventory_complete'] ?? true) !== false
    || ($textbookIntegration['contextual_cases_audited'] ?? null) !== 12
    || ($textbookIntegration['exception_pages_visual_or_ocr_reviewed'] ?? null) !== 35
    || ($textbookIntegration['ocr_engine'] ?? null) !== 'none_installed') {
    $failures[] = 'FT-1C manifest overstates individual example or visual/OCR completion';
}
$contextQueue = array_values(array_filter($queue, static fn (array $item): bool => ($item['queue_id'] ?? null) === 'context-unresolved-12'));
$ft1cQueueIds = ['textbook-ft1c-rights', 'license-quran-ws-v0.4.3', 'textbook-ft1c-owner-decisions', 'textbook-ft1c-page-113', 'textbook-ft1c-ocr-pages', 'textbook-ft1c-examples', 'textbook-ft1c-rule-crosswalk'];
foreach ($ft1cQueueIds as $queueId) {
    if (count(array_filter($queue, static fn (array $item): bool => ($item['queue_id'] ?? null) === $queueId)) !== 1) {
        $failures[] = "FT-1C review queue entry must appear exactly once: {$queueId}";
    }
}
if (count($contextQueue) !== 1 || ($contextQueue[0]['candidate_ids'] ?? null) !== $expectedContextIds) {
    $failures[] = 'FT-1C must retain the exact 12 contextual Sidecar candidate IDs';
} else {
    foreach ($expectedContextIds as $candidateId) {
        $outcomes = $sidecar['records'][$candidateId]['approved_contextual_outcomes'] ?? [];
        if (! is_array($outcomes) || $outcomes === []) {
            $failures[] = "FT-1C contextual candidate has no Sidecar outcome: {$candidateId}";
            continue;
        }
        foreach ($outcomes as $outcome) {
            if (($outcome['approval_status'] ?? null) !== 'owner_approved'
                || ($outcome['normalization_status'] ?? null) !== 'preserved_verbatim_for_no_resolver_in_phase3c') {
                $failures[] = "FT-1C contextual outcome was not kept verbatim-only: {$candidateId}";
            }
        }
    }
}
foreach (['textbook-source-index.json', 'textbook-page-coverage.md', 'textbook-page-extraction-audit.jsonl', 'textbook-rule-mapping.jsonl', 'textbook-example-index.jsonl', 'textbook-individual-example-inventory.jsonl', 'textbook-context-case-audit.jsonl', 'knowledge-conflict-audit.md', 'training-license-audit.md', 'dataset-quality-audit.md', 'dataset-statistics.md', 'training-readiness-report.md', 'textbook-page-review-images-manifest.json', 'textbook-iqlab-correction-proposal.md', 'textbook-rights-unresolved-review.jsonl', 'ft1c-local-pdf-continuation-report.md', 'manual-review-queue.jsonl'] as $file) {
    $expected = $manifest['output_hashes'][$file] ?? null;
    if (! is_string($expected) || ! is_file($dir.'/'.$file) || hash_file('sha256', $dir.'/'.$file) !== $expected) {
        $failures[] = "FT-1C output fingerprint mismatch: {$file}";
    }
}
if ($total !== (int) ($manifest['counts']['total'] ?? -1)) {
    $failures[] = 'manifest total count mismatch';
}
if ($failures !== []) {
    fwrite(STDERR, "DATASET_VALIDATION=FAIL\n".implode("\n", array_map(static fn (string $message): string => '- '.$message, $failures))."\n");
    exit(1);
}
fwrite(STDOUT, 'DATASET_VALIDATION=PASS rows='.$total.' train='.$splitRows['train'].' validation='.$splitRows['validation'].' test='.$splitRows['test'].' trace='.$total.' unique_questions='.count($questions).' family_groups='.count($groupSplits).PHP_EOL);
