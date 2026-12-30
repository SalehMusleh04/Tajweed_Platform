<?php

namespace App\Services\AiKnowledge;

/**
 * Applies only stable, machine-readable Rule Catalog conditions to the pinned
 * Quran text. Results are computed candidates and never become Pilot reviews.
 */
final class DeterministicTajweedRuleEngine
{
    private const MAX_SEARCH_RESULTS = 500;
    private const DAGGER_ALIF_OPTION = '__dagger_alif__';

    public function __construct(private readonly KnowledgeSnapshot $snapshot) {}

    public function applyToVerse(int $surahNumber, int $ayahNumber, array $context = []): array
    {
        $data = $this->snapshot->retrievalData();
        $verse = $this->snapshot->findVerse($surahNumber, $ayahNumber);
        if (! is_array($data) || ! is_array($verse)) {
            return ['status' => 'knowledge_unavailable', 'results' => [], 'reason' => 'validated_snapshot_or_verse_unavailable'];
        }

        $tokens = $this->tokens($verse['text_uthmani']);
        $results = [];
        $unresolved = [];
        $suppressedByPilotExclusion = 0;
        foreach (($data['rules'] ?? []) as $rule) {
            if (! is_array($rule) || ($rule['status'] ?? null) !== 'stable') {
                continue;
            }
            $pattern = $this->compilePattern($rule);
            if (($pattern['status'] ?? null) !== 'supported') {
                $unresolved[] = ['rule_id' => $rule['id'] ?? null, 'reason' => $pattern['reason'] ?? 'condition_not_machine_readable'];

                continue;
            }
            foreach ($this->matchPattern($tokens, $pattern, $rule) as [$first, $last]) {
                $contextStatus = $this->contextStatus($rule, $tokens, $first, $last, $context);
                if ($contextStatus === 'not_applicable') {
                    continue;
                }
                $start = $tokens[$first]['start'];
                $end = $tokens[$last]['end'];
                if ($this->overlapsUnsuitablePilotMaddCandidate($data, $rule, $surahNumber, $ayahNumber, $start, $end)) {
                    $suppressedByPilotExclusion++;

                    continue;
                }
                $text = $this->codePointSlice($verse['text_uthmani'], $start, $end);
                $candidateId = sprintf('computed:%d:%d:%s:%d:%d', $surahNumber, $ayahNumber, $rule['id'], $start, $end);
                $results[] = [
                    'candidate_id' => $candidateId,
                    'evidence_id' => $candidateId,
                    'kind' => 'computed_rule_candidate',
                    'status' => 'computed_candidate',
                    'context_status' => $contextStatus,
                    'rule_id' => $rule['id'],
                    'hukum_id' => $rule['hukum'] ?? null,
                    'rule_name_ar' => $rule['label']['ar'] ?? null,
                    'rule_condition' => $rule['case'],
                    'rule_scope' => $rule['scope'] ?? 'unknown',
                    'surah_number' => $surahNumber,
                    'ayah_number' => $ayahNumber,
                    'span' => ['start_code_point' => $start, 'end_code_point' => $end, 'indexing' => 'zero-based Unicode code points; end-exclusive'],
                    'target_text' => $text,
                    'detection_method' => 'stable_catalog_case_pattern_v1',
                    'review_status' => 'not_manually_reviewed',
                    'condition_status' => 'stable_catalog_pattern_matched',
                ];
            }
        }

        return [
            'status' => $unresolved === [] ? 'complete_for_machine_readable_stable_rules' : 'partial_with_unresolved_rules',
            'reference' => ['surah_number' => $surahNumber, 'ayah_number' => $ayahNumber],
            'reference_scope' => $this->isPilot($surahNumber, $ayahNumber) ? 'in_pilot' : 'outside_pilot',
            'snapshot_identity' => $data['identity'],
            'results' => $results,
            'match_count' => count($results),
            'suppressed_by_pilot_exclusion_count' => $suppressedByPilotExclusion,
            'unresolved_rule_count' => count($unresolved),
            'unresolved_rules' => $unresolved,
            'interpretation' => 'Computed candidates are not manually reviewed occurrences and do not expand the Pilot.',
        ];
    }

    /** Search the complete pinned Quran for one stable catalog rule. */
    public function searchRule(string $ruleId, ?int $surahNumber = null, ?int $ayahNumber = null, int $limit = self::MAX_SEARCH_RESULTS): array
    {
        $data = $this->snapshot->retrievalData();
        $rule = is_array($data) ? ($data['rules'][$ruleId] ?? null) : null;
        if (! is_array($rule) || ($rule['status'] ?? null) !== 'stable') {
            return ['status' => 'unresolved', 'rule_id' => $ruleId, 'results' => [], 'reason' => 'rule_not_stable_or_not_found'];
        }
        $pattern = $this->compilePattern($rule);
        if (($pattern['status'] ?? null) !== 'supported') {
            return ['status' => 'unresolved', 'rule_id' => $ruleId, 'results' => [], 'reason' => $pattern['reason'] ?? 'condition_not_machine_readable'];
        }

        $results = [];
        $suppressedByPilotExclusion = 0;
        $limit = max(1, min($limit, self::MAX_SEARCH_RESULTS));
        foreach (($data['verses'] ?? []) as $verse) {
            if (($surahNumber !== null && (int) $verse['surah_number'] !== $surahNumber)
                || ($ayahNumber !== null && (int) $verse['ayah_number'] !== $ayahNumber)) {
                continue;
            }
            $tokens = $this->tokens($verse['text_uthmani']);
            foreach ($this->matchPattern($tokens, $pattern, $rule) as [$first, $last]) {
                $start = $tokens[$first]['start'];
                $end = $tokens[$last]['end'];
                if ($this->overlapsUnsuitablePilotMaddCandidate($data, $rule, (int) $verse['surah_number'], (int) $verse['ayah_number'], $start, $end)) {
                    $suppressedByPilotExclusion++;

                    continue;
                }
                $candidateId = sprintf('computed:%d:%d:%s:%d:%d', $verse['surah_number'], $verse['ayah_number'], $ruleId, $start, $end);
                $results[] = [
                    'candidate_id' => $candidateId,
                    'evidence_id' => $candidateId,
                    'kind' => 'computed_rule_candidate',
                    'status' => 'computed_candidate',
                    'rule_id' => $ruleId,
                    'hukum_id' => $rule['hukum'] ?? null,
                    'surah_number' => (int) $verse['surah_number'],
                    'ayah_number' => (int) $verse['ayah_number'],
                    'span' => ['start_code_point' => $start, 'end_code_point' => $end, 'indexing' => 'zero-based Unicode code points; end-exclusive'],
                    'target_text' => $this->codePointSlice($verse['text_uthmani'], $start, $end),
                    'review_status' => 'not_manually_reviewed',
                    'context_status' => ($rule['scope'] ?? null) === 'across-words' ? 'context_required' : 'computed_candidate',
                ];
                if (count($results) >= $limit) {
                    break 2;
                }
            }
        }

        return [
            'status' => 'complete_for_rule_pattern',
            'rule_id' => $ruleId,
            'snapshot_identity' => $data['identity'],
            'results' => $results,
            'match_count' => count($results),
            'suppressed_by_pilot_exclusion_count' => $suppressedByPilotExclusion,
            'limit' => $limit,
            'truncated' => count($results) >= $limit,
            'interpretation' => 'All returned rows are computed candidates, not manually reviewed Pilot occurrences.',
        ];
    }

    /** Report which catalog entries this conservative condition interpreter can execute. */
    public function coverageMatrix(): array
    {
        $data = $this->snapshot->retrievalData();
        if (! is_array($data)) {
            return ['status' => 'knowledge_unavailable', 'rules' => []];
        }
        $rows = [];
        foreach (($data['rules'] ?? []) as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $pattern = ($rule['status'] ?? null) === 'stable' ? $this->compilePattern($rule) : ['status' => 'unresolved', 'reason' => 'catalog_status_is_not_stable'];
            $rows[] = [
                'rule_id' => $rule['id'] ?? null,
                'catalog_status' => $rule['status'] ?? 'unknown',
                'engine_status' => ($pattern['status'] ?? null) === 'supported' ? 'automatable' : 'unresolved',
                'reason' => $pattern['reason'] ?? null,
                'scope' => $rule['scope'] ?? null,
                'manual_review' => 'not_claimed_by_engine',
            ];
        }

        return [
            'status' => 'available',
            'catalog_rule_count' => count($rows),
            'automatable_count' => count(array_filter($rows, static fn (array $row): bool => $row['engine_status'] === 'automatable')),
            'unresolved_count' => count(array_filter($rows, static fn (array $row): bool => $row['engine_status'] === 'unresolved')),
            'rules' => $rows,
        ];
    }

    /** Execute every automatable stable catalog condition across all 114 surahs. */
    public function scanQuran(): array
    {
        $data = $this->snapshot->retrievalData();
        if (! is_array($data)) {
            return ['status' => 'knowledge_unavailable', 'verses_scanned' => 0, 'rules' => []];
        }
        $compiled = [];
        $unresolved = [];
        foreach (($data['rules'] ?? []) as $rule) {
            if (! is_array($rule) || ($rule['status'] ?? null) !== 'stable') {
                continue;
            }
            $pattern = $this->compilePattern($rule);
            if (($pattern['status'] ?? null) === 'supported') {
                $compiled[] = ['rule' => $rule, 'pattern' => $pattern];
            } else {
                $unresolved[] = ['rule_id' => $rule['id'] ?? null, 'reason' => $pattern['reason'] ?? 'condition_not_machine_readable'];
            }
        }

        $counts = [];
        $samples = [];
        $versesScanned = 0;
        $suppressedByPilotExclusion = 0;
        foreach (($data['verses'] ?? []) as $verse) {
            $tokens = $this->tokens($verse['text_uthmani']);
            $versesScanned++;
            foreach ($compiled as $entry) {
                $rule = $entry['rule'];
                $matches = $this->matchPattern($tokens, $entry['pattern'], $rule);
                if ($matches === []) {
                    continue;
                }
                $matches = array_values(array_filter($matches, function (array $match) use ($data, $rule, $verse, $tokens, &$suppressedByPilotExclusion): bool {
                    $suppressed = $this->overlapsUnsuitablePilotMaddCandidate(
                        $data,
                        $rule,
                        (int) $verse['surah_number'],
                        (int) $verse['ayah_number'],
                        $tokens[$match[0]]['start'],
                        $tokens[$match[1]]['end'],
                    );
                    $suppressedByPilotExclusion += (int) $suppressed;

                    return ! $suppressed;
                }));
                if ($matches === []) {
                    continue;
                }
                $id = $rule['id'];
                $counts[$id] = ($counts[$id] ?? 0) + count($matches);
                foreach (array_slice($matches, 0, 3) as [$first, $last]) {
                    if (count($samples[$id] ?? []) < 3) {
                        $samples[$id][] = [
                            'surah_number' => (int) $verse['surah_number'],
                            'ayah_number' => (int) $verse['ayah_number'],
                            'start_code_point' => $tokens[$first]['start'],
                            'end_code_point' => $tokens[$last]['end'],
                        ];
                    }
                }
            }
        }

        $ruleResults = [];
        foreach ($compiled as $entry) {
            $id = $entry['rule']['id'];
            $ruleResults[] = ['rule_id' => $id, 'match_count' => $counts[$id] ?? 0, 'sample_references' => $samples[$id] ?? []];
        }

        return [
            'status' => 'complete_scan_with_unresolved_rules',
            'snapshot_identity' => $data['identity'],
            'surah_count' => 114,
            'verse_count' => count($data['verses']),
            'verses_scanned' => $versesScanned,
            'automatable_rule_count' => count($compiled),
            'unresolved_rule_count' => count($unresolved),
            'total_computed_candidates' => array_sum($counts),
            'suppressed_by_pilot_exclusion_count' => $suppressedByPilotExclusion,
            'rules' => $ruleResults,
            'unresolved_rules' => $unresolved,
            'interpretation' => 'The scan applies stable machine-readable patterns only. Matches are computed candidates, never owner-reviewed occurrences.',
        ];
    }

    private function compilePattern(array $rule): array
    {
        $hukum = (string) ($rule['hukum'] ?? '');
        if (str_contains($hukum, '-tahhan')) {
            return ['status' => 'unresolved', 'reason' => 'alternate_tafkheem_classification_not_selected_for_engine'];
        }
        if (($rule['needsReview'] ?? false) === true) {
            return ['status' => 'unresolved', 'reason' => 'catalog_marks_condition_needs_review'];
        }
        if (str_contains((string) ($rule['notes']['ar'] ?? ''), 'حال الوقف فقط')) {
            return ['status' => 'unresolved', 'reason' => 'rule_is_waqf_specific_and_requires_explicit_context'];
        }
        $case = $rule['case'] ?? null;
        if (! is_string($case) || $case === '' || str_contains($case, "\n") || str_contains($case, ':')) {
            return ['status' => 'unresolved', 'reason' => 'case_is_prose_or_location_specific'];
        }
        if (preg_match('/غير مدغم|همزة وصل|واو صغيرة|ياء صغيرة/u', $case) === 1) {
            return ['status' => 'unresolved', 'reason' => 'case_contains_contextual_or_named_sign_not_compiled'];
        }

        if (str_contains($case, '+')) {
            $terms = preg_split('/\s*\+\s*/u', trim($case));
            $compiled = [];
            foreach ($terms ?: [] as $term) {
                $options = $this->termOptions($term);
                if ($options === []) {
                    return ['status' => 'unresolved', 'reason' => 'case_term_not_a_supported_character_set'];
                }
                $compiled[] = $options;
            }
            if (count($compiled) < 2) {
                return ['status' => 'unresolved', 'reason' => 'case_sequence_incomplete'];
            }

            return ['status' => 'supported', 'terms' => $compiled, 'term_indexes' => $this->indexTerms($compiled)];
        }

        $options = $this->termOptions($case);
        if ($options === []) {
            return ['status' => 'unresolved', 'reason' => 'case_is_not_a_supported_grapheme_pattern'];
        }

        $compiled = [$options];

        return ['status' => 'supported', 'terms' => $compiled, 'term_indexes' => $this->indexTerms($compiled)];
    }

    private function termOptions(string $term): array
    {
        $term = trim($term);
        if (preg_match('/^\[(.*)\]$/us', $term, $match) === 1) {
            $inner = preg_replace('/الألف الخنجرية/u', '', trim($match[1])) ?? trim($match[1]);
            $daggerAlifPhrase = "\u{0627}\u{0644}\u{0623}\u{0644}\u{0641} \u{0627}\u{0644}\u{062E}\u{0646}\u{062C}\u{0631}\u{064A}\u{0629}";
            $inner = str_replace($daggerAlifPhrase, self::DAGGER_ALIF_OPTION, trim($match[1]));
            $rawOptions = preg_split('/\s+/u', trim($inner), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } else {
            $rawOptions = [$term];
        }
        $options = [];
        foreach ($rawOptions as $rawOption) {
            if ($rawOption === self::DAGGER_ALIF_OPTION) {
                $options[] = [self::DAGGER_ALIF_OPTION];

                continue;
            }
            $clusters = $this->graphemes($rawOption);
            if ($clusters !== [] && count($clusters) <= 4) {
                $valid = true;
                foreach ($clusters as $cluster) {
                    if (preg_match('/\p{L}/u', $cluster['base']) !== 1) {
                        $valid = false;
                        break;
                    }
                }
                if ($valid) {
                    $options[] = array_column($clusters, 'text');
                }
            }
        }

        return $options;
    }

    private function matchPattern(array $tokens, array $pattern, array $rule): array
    {
        $matches = [];
        $count = count($tokens);
        foreach (array_keys($tokens) as $start) {
            $states = [[$start, $start]];
            foreach ($pattern['terms'] as $termIndex => $options) {
                $nextStates = [];
                foreach ($states as [$cursor, $last]) {
                    if ($termIndex > 0
                        && str_ends_with((string) ($rule['hukum'] ?? ''), '-tanween')
                        && isset($tokens[$cursor], $tokens[$cursor + 1], $tokens[$last])
                        && in_array($tokens[$cursor]['base'], ["\u{0627}", "\u{0649}"], true)
                        && $tokens[$cursor]['word_index'] === $tokens[$last]['word_index']
                        && $tokens[$cursor + 1]['word_index'] === $tokens[$cursor]['word_index'] + 1
                        && str_contains($tokens[$last]['text'], "\u{064B}")) {
                        // Written fatḥ tanween alif is a carrier; the ruling's next letter starts the following word.
                        $cursor++;
                    }
                    $termOptions = array_merge(
                        $pattern['term_indexes'][$termIndex][$tokens[$cursor]['base'] ?? ''] ?? [],
                        $pattern['term_indexes'][$termIndex]['*'] ?? [],
                    );
                    foreach ($termOptions as $option) {
                        if ($option === [self::DAGGER_ALIF_OPTION]) {
                            if (isset($tokens[$last]) && $this->hasDaggerAlif($tokens[$last])) {
                                $nextStates[] = [$cursor, $last];
                            } elseif (isset($tokens[$cursor]) && $this->hasDaggerAlif($tokens[$cursor])) {
                                $nextStates[] = [$cursor + 1, $cursor];
                            }

                            continue;
                        }
                        if (! isset($tokens[$cursor])) {
                            continue;
                        }
                        $end = $cursor + count($option) - 1;
                        if ($end >= $count) {
                            continue;
                        }
                        $valid = true;
                        foreach ($option as $offset => $expected) {
                            if (! $this->graphemeMatches(
                                $expected,
                                $tokens[$cursor + $offset],
                                ($rule['hukum'] ?? null) === 'madd-tabee-kalimi' && $termIndex === 1,
                                ($rule['hukum'] ?? null) === 'iqlab-noon',
                            )) {
                                $valid = false;
                                break;
                            }
                        }
                        if ($valid) {
                            $nextStates[] = [$end + 1, $end];
                        }
                    }
                }
                $states = $nextStates;
                if ($states === []) {
                    break;
                }
            }
            foreach ($states as [, $end]) {
                if (($rule['scope'] ?? null) === 'within-word' && $tokens[$start]['word_index'] !== $tokens[$end]['word_index']) {
                    continue;
                }
                if (($rule['scope'] ?? null) === 'across-words' && $tokens[$start]['word_index'] === $tokens[$end]['word_index']) {
                    continue;
                }
                $matches[] = [$start, $end];
            }
        }

        $unique = [];
        foreach ($matches as [$first, $last]) {
            $unique[$first.':'.$last] = [$first, $last];
        }

        return array_values($unique);
    }

    private function indexTerms(array $terms): array
    {
        $indexed = [];
        foreach ($terms as $termIndex => $options) {
            foreach ($options as $option) {
                if ($option === [self::DAGGER_ALIF_OPTION]) {
                    $indexed[$termIndex]['*'][] = $option;

                    continue;
                }
                $first = $this->graphemes($option[0] ?? '')[0]['base'] ?? null;
                if (is_string($first)) {
                    $indexed[$termIndex][$first][] = $option;
                }
            }
        }

        return $indexed;
    }

    private function contextStatus(array $rule, array $tokens, int $first, int $last, array $context): string
    {
        $hukum = (string) ($rule['hukum'] ?? '');
        if ($hukum === 'madd-tabee-kalimi') {
            $next = $tokens[$last + 1] ?? null;
            if (is_array($next) && $next['word_index'] === $tokens[$last]['word_index']
                && in_array($next['base'], ['ء', 'أ', 'إ', 'ؤ', 'ئ'], true)) {
                return 'not_applicable';
            }
            if (($tokens[$last]['word_last'] ?? false) && is_array($next)
                && $next['word_index'] === $tokens[$last]['word_index'] + 1
                && in_array($next['base'], ['ء', 'أ', 'إ', 'ؤ', 'ئ'], true)) {
                $mode = $context['mode'] ?? null;
                if ($mode === 'wasl') {
                    return 'not_applicable';
                }
                if ($mode === 'waqf') {
                    return 'computed_candidate';
                }

                return 'context_required';
            }
        }
        $requiresStop = in_array($hukum, ['madd-iwad', 'qalqalah-mutatarrifa'], true)
            || str_contains((string) ($rule['label']['ar'] ?? ''), 'عند الوقف');
        if (($rule['scope'] ?? null) !== 'across-words' && ! $requiresStop) {
            return 'computed_candidate';
        }
        $mode = $context['mode'] ?? null;
        if (($rule['scope'] ?? null) === 'across-words') {
            $leftSpan = $this->wordSpan($tokens, $tokens[$first]['word_index']);
            $rightSpan = $this->wordSpan($tokens, $tokens[$last]['word_index']);
            foreach (($context['word_boundaries'] ?? []) as $boundary) {
                if (($boundary['left_word_span'] ?? null) === $leftSpan && ($boundary['right_word_span'] ?? null) === $rightSpan) {
                    $mode = $boundary['mode'] ?? null;
                    break;
                }
            }
        }
        if ($requiresStop) {
            return match ($mode) {
                'waqf' => 'applicable',
                'wasl' => 'not_applicable',
                default => 'context_required',
            };
        }
        if ($mode === 'wasl') {
            return 'applicable';
        }
        if ($mode === 'waqf') {
            return 'not_applicable';
        }

        return 'context_required';
    }

    private function wordSpan(array $tokens, int $wordIndex): array
    {
        $wordTokens = array_values(array_filter($tokens, static fn (array $token): bool => $token['word_index'] === $wordIndex));

        return [$wordTokens[0]['start'], $wordTokens[array_key_last($wordTokens)]['end']];
    }

    private function tokens(string $text): array
    {
        preg_match_all('/\S+/u', $text, $words, PREG_OFFSET_CAPTURE);
        $tokens = [];
        foreach ($words[0] as $wordIndex => [$word, $byteOffset]) {
            $wordStart = mb_strlen(substr($text, 0, $byteOffset), 'UTF-8');
            $offset = 0;
            foreach ($this->graphemes($word) as $cluster) {
                $length = mb_strlen($cluster['text'], 'UTF-8');
                $tokens[] = [
                    'text' => $cluster['text'],
                    'base' => $cluster['base'],
                    'start' => $wordStart + $offset,
                    'end' => $wordStart + $offset + $length,
                    'word_index' => $wordIndex,
                    'word_last' => $offset + $length === mb_strlen($word, 'UTF-8'),
                ];
                $offset += $length;
            }
        }

        return $tokens;
    }

    private function graphemes(string $text): array
    {
        $characters = mb_str_split($text, 1, 'UTF-8');
        $clusters = [];
        foreach ($characters as $character) {
            if (preg_match('/\p{M}/u', $character) === 1 && $clusters !== []) {
                $clusters[array_key_last($clusters)]['text'] .= $character;

                continue;
            }
            $clusters[] = ['base' => $character, 'text' => $character];
        }

        return $clusters;
    }

    private function graphemeMatches(string $expected, array $actual, bool $maddLetter = false, bool $iqlabNun = false): bool
    {
        $expectedCluster = $this->graphemes($expected)[0] ?? null;
        if (! is_array($expectedCluster) || $expectedCluster['base'] !== ($actual['base'] ?? null)) {
            return false;
        }
        $expectedMarks = $this->comparisonMarks(mb_substr($expected, 1, null, 'UTF-8'));
        $actualMarks = $this->comparisonMarks(mb_substr((string) $actual['text'], 1, null, 'UTF-8'));
        if ($iqlabNun && $expectedCluster['base'] === "\u{0646}" && in_array("\u{06E2}", $actualMarks, true)) {
            // Tanzil uses the Quranic small-meem sign on the nun for iqlab.
            return true;
        }
        if (in_array($expectedCluster['base'], ['ن', 'م'], true) && $expectedMarks === ['ْ'] && $actualMarks === [] && ($actual['word_last'] ?? false)) {
            // The pinned Tanzil text can omit visible sukun on a final sakin nun/meem.
            return true;
        }
        if ($maddLetter && $expectedMarks === []) {
            $vowels = ['َ', 'ُ', 'ِ', 'ً', 'ٌ', 'ٍ'];
            if (array_intersect($vowels, $actualMarks) !== []) {
                return false;
            }
        }

        return array_diff($expectedMarks, $actualMarks) === [];
    }

    private function comparisonMarks(string $marks): array
    {
        $characters = mb_str_split($marks, 1, 'UTF-8');
        $characters = array_map(static fn (string $mark): string => $mark === 'ۡ' ? 'ْ' : $mark, $characters);
        sort($characters);

        return $characters;
    }

    private function hasDaggerAlif(array $token): bool
    {
        return str_contains((string) ($token['text'] ?? ''), "\u{0670}");
    }

    private function codePointSlice(string $text, int $start, int $end): string
    {
        return mb_substr($text, $start, $end - $start, 'UTF-8');
    }

    private function overlapsUnsuitablePilotMaddCandidate(array $data, array $rule, int $surah, int $ayah, int $start, int $end): bool
    {
        if (! str_starts_with((string) ($rule['hukum'] ?? ''), 'madd-') || ! $this->isPilot($surah, $ayah)) {
            return false;
        }

        foreach (($data['candidates'] ?? []) as $candidate) {
            if ((int) ($candidate['surah_number'] ?? 0) !== $surah
                || (int) ($candidate['ayah_number'] ?? 0) !== $ayah
                || ($candidate['reviewer_decision'] ?? null) !== 'unsuitable'
                || ! str_starts_with((string) ($candidate['rule']['hukum'] ?? ''), 'madd-')) {
                continue;
            }

            $candidateStart = (int) ($candidate['span']['start_code_point'] ?? -1);
            $candidateEnd = (int) ($candidate['span']['end_code_point'] ?? -1);
            if ($candidateStart >= 0 && $candidateEnd > $candidateStart && $start < $candidateEnd && $end > $candidateStart) {
                return true;
            }
        }

        return false;
    }

    private function isPilot(int $surahNumber, int $ayahNumber): bool
    {
        $counts = [108 => 3, 109 => 6, 110 => 3, 111 => 5, 112 => 4, 113 => 5, 114 => 6];

        return isset($counts[$surahNumber]) && $ayahNumber >= 1 && $ayahNumber <= $counts[$surahNumber];
    }
}
