<?php

use App\Services\AiKnowledge\DeterministicTajweedRuleEngine;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$snapshot = app(KnowledgeSnapshot::class)->retrievalData();
$engine = app(DeterministicTajweedRuleEngine::class);
$coverage = collect($engine->coverageMatrix()['rules'])->keyBy('rule_id');
$verses = [];

foreach ($snapshot['candidates'] as $candidate) {
    $key = $candidate['surah_number'].':'.$candidate['ayah_number'];
    $verses[$key] = [(int) $candidate['surah_number'], (int) $candidate['ayah_number']];
}

$computedByVerse = [];
foreach ($verses as $key => [$surah, $ayah]) {
    $computedByVerse[$key] = $engine->applyToVerse($surah, $ayah)['results'];
}

$counts = ['exact_rule_and_span' => 0, 'same_rule_and_overlapping_span' => 0, 'no_match' => 0];
$differences = [];
$overlapSummary = [];
$overlapSamples = [];
$computedKeys = [];
foreach ($computedByVerse as $key => $results) {
    [$surah, $ayah] = array_map('intval', explode(':', $key));
    foreach ($results as $result) {
        $computedKeys[implode(':', [$surah, $ayah, $result['rule_id'], $result['span']['start_code_point'], $result['span']['end_code_point']])] = true;
    }
}

foreach ($snapshot['candidates'] as $candidate) {
    $verseKey = $candidate['surah_number'].':'.$candidate['ayah_number'];
    $sameRuleMatches = array_values(array_filter(
        $computedByVerse[$verseKey] ?? [],
        static fn (array $result): bool => $result['rule_id'] === $candidate['rule_id'],
    ));
    $exact = array_filter($sameRuleMatches, static fn (array $result): bool =>
        $result['span']['start_code_point'] === $candidate['span']['start_code_point']
        && $result['span']['end_code_point'] === $candidate['span']['end_code_point']);
    $overlapping = array_filter($sameRuleMatches, static fn (array $result): bool =>
        $result['span']['start_code_point'] < $candidate['span']['end_code_point']
        && $result['span']['end_code_point'] > $candidate['span']['start_code_point']);

    if ($exact !== []) {
        $counts['exact_rule_and_span']++;
    } elseif ($overlapping !== []) {
        $counts['same_rule_and_overlapping_span']++;
        $result = array_values($overlapping)[0];
        $candidateStart = (int) $candidate['span']['start_code_point'];
        $candidateEnd = (int) $candidate['span']['end_code_point'];
        $computedStart = (int) $result['span']['start_code_point'];
        $computedEnd = (int) $result['span']['end_code_point'];
        $relationship = $computedStart <= $candidateStart && $computedEnd >= $candidateEnd
            ? 'computed_span_contains_pilot_span'
            : ($candidateStart <= $computedStart && $candidateEnd >= $computedEnd
                ? 'pilot_span_contains_computed_span'
                : 'partial_crossing_overlap');
        $overlapSummary[$candidate['rule_id']][$relationship] = ($overlapSummary[$candidate['rule_id']][$relationship] ?? 0) + 1;
        if (count($overlapSamples) < 100) {
            $overlapSamples[] = [
                'candidate_id' => $candidate['candidate_id'],
                'rule_id' => $candidate['rule_id'],
                'relationship' => $relationship,
                'pilot_text' => $candidate['target_text'],
                'computed_text' => $result['target_text'],
                'pilot_span' => $candidate['span'],
                'computed_span' => $result['span'],
            ];
        }
    } else {
        $counts['no_match']++;
        $ruleCoverage = $coverage->get($candidate['rule_id']);
        $sameRuleMatchesForDiagnosis = array_values(array_map(
            static fn (array $result): array => [
                'target_text' => $result['target_text'],
                'span' => $result['span'],
                'context_status' => $result['context_status'] ?? null,
            ],
            $sameRuleMatches,
        ));
        $differences[] = [
            'candidate_id' => $candidate['candidate_id'],
            'rule_id' => $candidate['rule_id'],
            'pilot_target_text' => $candidate['target_text'],
            'pilot_span' => $candidate['span'],
            'engine_status' => $ruleCoverage['engine_status'] ?? 'missing',
            'reason' => $ruleCoverage['reason'] ?? null,
            'same_rule_computed_matches_on_verse' => $sameRuleMatchesForDiagnosis,
            'reviewer_decision' => $candidate['reviewer_decision'] ?? null,
        ];
    }
}

$excluded = array_values(array_filter($snapshot['candidates'], static fn (array $candidate): bool =>
    ($candidate['reviewer_decision'] ?? null) === 'unsuitable'));
$excludedOverlaps = [];
foreach ($excluded as $candidate) {
    $verseKey = $candidate['surah_number'].':'.$candidate['ayah_number'];
    foreach ($computedByVerse[$verseKey] ?? [] as $result) {
        if ($result['span']['start_code_point'] < $candidate['span']['end_code_point']
            && $result['span']['end_code_point'] > $candidate['span']['start_code_point']) {
            $excludedHukum = (string) ($candidate['rule']['hukum'] ?? '');
            $computedHukum = (string) ($snapshot['rules'][$result['rule_id']]['hukum'] ?? '');
            $excludedOverlaps[] = [
                'excluded_candidate_id' => $candidate['candidate_id'],
                'computed_rule_id' => $result['rule_id'],
                'same_madd_family' => str_starts_with($excludedHukum, 'madd-') && str_starts_with($computedHukum, 'madd-'),
                'computed_span' => $result['span'],
            ];
        }
    }
}

echo json_encode([
    'pilot_candidate_count' => count($snapshot['candidates']),
    'pilot_verse_count' => count($verses),
    'comparison' => $counts,
    'overlap_summary_by_rule_and_span_relationship' => $overlapSummary,
    'overlap_samples' => $overlapSamples,
    'computed_candidates_in_pilot_not_in_manual_candidate_list' => count(array_diff_key($computedKeys, array_flip(array_map(
        static fn (array $candidate): string => implode(':', [
            $candidate['surah_number'],
            $candidate['ayah_number'],
            $candidate['rule_id'],
            $candidate['span']['start_code_point'],
            $candidate['span']['end_code_point'],
        ]),
        $snapshot['candidates'],
    )))),
    'differences' => $differences,
    'excluded_candidate_count' => count($excluded),
    'computed_overlaps_with_excluded_candidate' => $excludedOverlaps,
    'same_madd_family_overlaps_with_excluded_candidate' => count(array_filter($excludedOverlaps, static fn (array $overlap): bool => $overlap['same_madd_family'])),
    'other_family_overlaps_with_excluded_candidate' => count(array_filter($excludedOverlaps, static fn (array $overlap): bool => ! $overlap['same_madd_family'])),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
