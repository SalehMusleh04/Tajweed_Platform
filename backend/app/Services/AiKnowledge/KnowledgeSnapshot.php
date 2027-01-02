<?php

namespace App\Services\AiKnowledge;

use InvalidArgumentException;
use JsonException;

/**
 * Read-only loader and structural integrity validator for the pinned Pilot sources.
 * This class does not import data, repair files, or decide runtime recitation context.
 */
final class KnowledgeSnapshot
{
    private const EXPECTED_HASHES = [
        'quran' => '6933e133dd56db778c801bf738848454e43648105a151e8d84d86a7cae39ec5f',
        'pilot' => 'be209790ea254a4d70530810e5a9c97953e711861d69cf0cae44a8d5205101ea',
        'catalog' => '86febf3e1ff118cc0af750036f01f5882cbeb902ca6a021516bb78d321e4eb12',
        'schema' => 'a4e9eecd4dd5ccfa8b5a5211fe81b70f0d8d962db1da5387698783514d0bc2cc',
        'checksums' => '97201f9964ae146ab05cb204f689e2eda80930560afde55222f9d8934ec51cb0',
    ];

    private array $paths;

    private array $expectedHashes;

    private ?array $validatedSnapshot = null;

    /** @var array<string, array> Candidate records validated from the same Pilot JSON read. */
    private array $candidateRecords = [];

    /** @var array<string, array> Rule records validated from the same catalog read. */
    private array $ruleRecords = [];

    /** @var array<string, array> Supporting catalog indexes from the validated catalog document. */
    private array $catalogRecords = [];

    private ?string $snapshotIdentity = null;

    /**
     * Paths and expected hashes are injectable only to allow isolated fixture tests.
     * Normal application construction uses the pinned repository defaults.
     */
    public function __construct(array $paths = [], array $expectedHashes = [])
    {
        $this->paths = array_replace([
            'quran' => base_path('storage/app/ai-knowledge/quran-uthmani.txt'),
            'pilot' => base_path('../reports/pilot-tajweed-review.json'),
            'catalog' => base_path('storage/app/ai-knowledge/quran-ws/tajweed-rules-v0.4.3.json'),
            'schema' => base_path('storage/app/ai-knowledge/quran-ws/tajweed-rules.schema.json'),
            'checksums' => base_path('storage/app/ai-knowledge/quran-ws/SHA256SUMS.txt'),
        ], $paths);
        $this->expectedHashes = array_replace(self::EXPECTED_HASHES, $expectedHashes);
    }

    /** Validate each source independently, then validate cross-source Pilot integrity. */
    public function validate(): array
    {
        if ($this->validatedSnapshot !== null) {
            return $this->validatedSnapshot;
        }

        $result = [
            'valid' => false,
            'sources' => [],
            'quran' => ['surah_count' => 0, 'verse_count' => 0, 'verses' => []],
            'pilot' => ['verse_count' => 0, 'candidate_count' => 0, 'decision_counts' => [], 'review_status_counts' => [], 'ruling_snapshot_valid' => false],
            'catalog' => ['topic_count' => 0, 'category_count' => 0, 'hukum_count' => 0, 'rule_count' => 0, 'rule_status_counts' => [], 'referenced_rule_status_counts' => []],
            'eligibility' => ['eligible_count' => 0, 'excluded_counts' => []],
            'errors' => [],
            'warnings' => [
                'The local Rule Catalog Schema is not a schema for the Pilot JSON; Pilot validation is explicit structural validation.',
                'Contextual wasl/waqf applicability is not evaluated by Phase 1.',
            ],
        ];

        if (! extension_loaded('mbstring')) {
            $this->addError($result, 'runtime', 'unicode_extension_missing', 'The mbstring PHP extension is required; byte-offset fallback is prohibited.');
            foreach (array_keys($this->paths) as $source) {
                $result['sources'][$source] = ['status' => 'unavailable', 'code' => 'unicode_extension_missing'];
            }
            $this->validatedSnapshot = $result;

            return $result;
        }

        $quran = $this->readSource('quran', $result);
        $pilot = $this->readJsonSource('pilot', $result);
        $catalog = $this->readJsonSource('catalog', $result);
        $schema = $this->readJsonSource('schema', $result);
        $this->readSource('checksums', $result);

        $quranIndex = [];
        $candidateRecords = [];
        if ($quran !== null) {
            $errorCount = count($result['errors']);
            $quranIndex = $this->parseQuran($quran, $result);
            $result['quran']['verses'] = $quranIndex;
            if (count($result['errors']) > $errorCount) {
                $result['sources']['quran']['status'] = 'invalid';
                $result['sources']['quran']['code'] = 'structural_validation_failed';
            }
        }

        $ruleIndex = [];
        if ($catalog !== null) {
            $errorCount = count($result['errors']);
            $ruleIndex = $this->parseCatalog($catalog, $schema, $result);
            $this->ruleRecords = $ruleIndex;
            if (count($result['errors']) > $errorCount) {
                $result['sources']['catalog']['status'] = 'invalid';
                $result['sources']['catalog']['code'] = 'structural_validation_failed';
            } else {
                $this->catalogRecords = array_intersect_key($catalog, array_flip(['topics', 'categories', 'hukums']));
            }
            foreach (array_slice($result['errors'], $errorCount) as $error) {
                if (($error['source'] ?? null) === 'schema') {
                    $result['sources']['schema']['status'] = 'invalid';
                    $result['sources']['schema']['code'] = $error['code'];
                }
            }
        }

        if ($pilot !== null) {
            $this->validatePilot(
                $pilot,
                $quranIndex,
                $ruleIndex,
                $result,
                ($result['sources']['quran']['status'] ?? null) === 'valid',
                ($result['sources']['catalog']['status'] ?? null) === 'valid',
                $candidateRecords,
            );
        }

        $result['valid'] = $result['errors'] === [];
        if ($result['valid'] && ($result['pilot']['ruling_snapshot_valid'] ?? false)) {
            $sourceHashes = [];
            foreach (['quran', 'pilot', 'catalog', 'schema', 'checksums'] as $sourceName) {
                $sourceHashes[] = $result['sources'][$sourceName]['sha256'] ?? '';
            }
            $this->snapshotIdentity = hash('sha256', implode('|', $sourceHashes));
            $this->candidateRecords = $candidateRecords;
        }
        $this->validatedSnapshot = $result;

        return $result;
    }

    /** Exact, internal Quran reference lookup. Returns null when the source/reference is unavailable. */
    public function findVerse(int $surahNumber, int $ayahNumber): ?array
    {
        $result = $this->validate();
        if (($result['sources']['quran']['status'] ?? null) !== 'valid' || $surahNumber < 1 || $ayahNumber < 1) {
            return null;
        }

        return $result['quran']['verses']["{$surahNumber}:{$ayahNumber}"] ?? null;
    }

    /**
     * Return the indexes built during the validated snapshot read. No source is reopened,
     * reparsed, or independently trusted by the retrieval service.
     */
    public function retrievalData(): ?array
    {
        $result = $this->validate();
        if (! $result['valid'] || ! ($result['pilot']['ruling_snapshot_valid'] ?? false) || $this->snapshotIdentity === null) {
            return null;
        }

        return [
            'identity' => $this->snapshotIdentity,
            'verses' => $result['quran']['verses'],
            'candidates' => $this->candidateRecords,
            'rules' => $this->ruleRecords,
            'catalog' => $this->catalogRecords,
            'reading_profile' => [
                'riwayah' => 'hafs-an-asim',
                'tariq' => 'al-shatibiyyah',
            ],
        ];
    }

    /** Re-read and revalidate all pinned files after an operator-controlled refresh. */
    public function refresh(): array
    {
        $this->validatedSnapshot = null;
        $this->candidateRecords = [];
        $this->ruleRecords = [];
        $this->catalogRecords = [];
        $this->snapshotIdentity = null;

        return $this->validate();
    }

    /** Return a zero-based, end-exclusive Unicode code-point slice. */
    public static function sliceCodePoints(string $text, int $start, int $end): string
    {
        if (! extension_loaded('mbstring') || ! mb_check_encoding($text, 'UTF-8')) {
            throw new RuntimeException('Valid UTF-8 and mbstring are required for code-point slicing.');
        }
        if ($start < 0 || $end < $start || $end > mb_strlen($text, 'UTF-8')) {
            throw new InvalidArgumentException('Code-point slice range is invalid.');
        }

        return mb_substr($text, $start, $end - $start, 'UTF-8');
    }

    private function readSource(string $name, array &$result): ?string
    {
        $path = $this->paths[$name] ?? null;
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            $this->sourceError($result, $name, 'source_missing', 'Pinned source file is missing or unreadable.');

            return null;
        }

        $bytes = file_get_contents($path);
        if (! is_string($bytes)) {
            $this->sourceError($result, $name, 'source_read_failed', 'Pinned source file could not be read.');

            return null;
        }

        $actualHash = hash('sha256', $bytes);
        $expectedHash = $this->expectedHashes[$name] ?? null;
        if (! is_string($expectedHash) || ! hash_equals(strtolower($expectedHash), $actualHash)) {
            $this->sourceError($result, $name, 'checksum_mismatch', 'Pinned source SHA-256 does not match the frozen contract.', [
                'expected_sha256' => $expectedHash,
                'actual_sha256' => $actualHash,
            ]);

            return null;
        }

        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $this->sourceError($result, $name, 'invalid_utf8', 'Pinned source is not valid UTF-8.');

            return null;
        }

        $result['sources'][$name] = ['status' => 'valid', 'sha256' => $actualHash];

        return $bytes;
    }

    private function readJsonSource(string $name, array &$result): ?array
    {
        $bytes = $this->readSource($name, $result);
        if ($bytes === null) {
            return null;
        }

        try {
            $decoded = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->sourceError($result, $name, 'invalid_json', 'Pinned JSON source could not be parsed.', [
                'json_error' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! is_array($decoded)) {
            $this->sourceError($result, $name, 'invalid_json_root', 'Pinned JSON source must have an object or array root.');

            return null;
        }

        return $decoded;
    }

    private function parseQuran(string $bytes, array &$result): array
    {
        $verses = [];
        $surahs = [];
        $lastSurah = 0;
        $lastAyah = 0;
        $lines = preg_split('/\r\n|\n|\r/', $bytes);

        foreach ($lines as $lineNumber => $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (! preg_match('/^(\d+)\|(\d+)\|(.+)$/u', $line, $matches)) {
                $this->addError($result, 'quran', 'malformed_verse_line', 'Quran record is not in surah|ayah|text form.', ['line' => $lineNumber + 1]);

                continue;
            }

            $surah = (int) $matches[1];
            $ayah = (int) $matches[2];
            $text = $matches[3];
            $key = "{$surah}:{$ayah}";

            if ($surah < 1 || $surah > 114 || $ayah < 1 || $text === '') {
                $this->addError($result, 'quran', 'invalid_verse_reference', 'Quran record has an invalid reference or empty text.', ['line' => $lineNumber + 1]);

                continue;
            }
            if (isset($verses[$key])) {
                $this->addError($result, 'quran', 'duplicate_verse_reference', 'Quran source contains a duplicate surah/ayah reference.', ['reference' => $key]);

                continue;
            }

            if ($lastSurah === 0 && ($surah !== 1 || $ayah !== 1)) {
                $this->addError($result, 'quran', 'invalid_first_reference', 'Quran source must begin at 1:1.');
            } elseif ($surah === $lastSurah && $ayah !== $lastAyah + 1) {
                $this->addError($result, 'quran', 'non_contiguous_ayah_sequence', 'Quran source has a gap or ordering issue within a surah.', ['reference' => $key]);
            } elseif ($surah !== $lastSurah && $lastSurah !== 0 && ($surah !== $lastSurah + 1 || $ayah !== 1)) {
                $this->addError($result, 'quran', 'non_contiguous_surah_sequence', 'Quran source has a gap or ordering issue between surahs.', ['reference' => $key]);
            }

            $verses[$key] = [
                'surah_number' => $surah,
                'ayah_number' => $ayah,
                'text_uthmani' => $text,
            ];
            $surahs[$surah] = true;
            $lastSurah = $surah;
            $lastAyah = $ayah;
        }

        $result['quran']['surah_count'] = count($surahs);
        $result['quran']['verse_count'] = count($verses);
        if (count($surahs) !== 114) {
            $this->addError($result, 'quran', 'unexpected_surah_count', 'Quran source does not contain 114 distinct surahs.', ['actual' => count($surahs)]);
        }
        if (count($verses) !== 6236) {
            $this->addError($result, 'quran', 'unexpected_verse_count', 'Quran source does not contain 6,236 numbered verses.', ['actual' => count($verses)]);
        }
        if ($lastSurah !== 114) {
            $this->addError($result, 'quran', 'unexpected_final_surah', 'Quran source does not end in surah 114.');
        }

        return $verses;
    }

    private function parseCatalog(?array $catalog, ?array $schema, array &$result): array
    {
        if ($catalog === null) {
            return [];
        }

        foreach (['topics', 'categories', 'hukums', 'rules'] as $key) {
            if (! isset($catalog[$key]) || ! is_array($catalog[$key])) {
                $this->addError($result, 'catalog', 'catalog_structure_invalid', "Rule catalog is missing its {$key} array.");

                return [];
            }
        }
        if ($schema === null || ! isset($schema['$schema'], $schema['type'])) {
            $this->addError($result, 'schema', 'catalog_schema_structure_invalid', 'Rule catalog schema is not a recognizable JSON Schema document.');
        }
        if (($catalog['riwayah'] ?? null) !== 'hafs-an-asim') {
            $this->addError($result, 'catalog', 'unsupported_catalog_reading_profile', 'Rule catalog reading profile is not the pinned Hafs an Asim profile.');
        }

        $result['catalog']['topic_count'] = count($catalog['topics']);
        $result['catalog']['category_count'] = count($catalog['categories']);
        $result['catalog']['hukum_count'] = count($catalog['hukums']);
        $result['catalog']['rule_count'] = count($catalog['rules']);

        $topicIds = [];
        foreach ($catalog['topics'] as $topic) {
            if (! is_array($topic) || ! is_string($topic['id'] ?? null) || isset($topicIds[$topic['id']])) {
                $this->addError($result, 'catalog', 'catalog_topic_invalid', 'Catalog topic is malformed or has a duplicate ID.');

                continue;
            }
            $topicIds[$topic['id']] = true;
        }

        $categoryIds = [];
        foreach ($catalog['categories'] as $category) {
            if (! is_array($category) || ! is_string($category['id'] ?? null) || ! is_string($category['topic'] ?? null) || isset($categoryIds[$category['id']])) {
                $this->addError($result, 'catalog', 'catalog_category_invalid', 'Catalog category is malformed or has a duplicate ID.');

                continue;
            }
            if (! isset($topicIds[$category['topic']])) {
                $this->addError($result, 'catalog', 'catalog_category_topic_unknown', 'Catalog category references an unknown topic.', ['category_id' => $category['id']]);
            }
            $categoryIds[$category['id']] = true;
        }

        $hukumIds = [];
        foreach ($catalog['hukums'] as $hukum) {
            if (! is_array($hukum) || ! is_string($hukum['id'] ?? null) || ! is_string($hukum['category'] ?? null) || isset($hukumIds[$hukum['id']])) {
                $this->addError($result, 'catalog', 'catalog_hukum_invalid', 'Catalog hukum is malformed or has a duplicate ID.');

                continue;
            }
            if (! isset($categoryIds[$hukum['category']])) {
                $this->addError($result, 'catalog', 'catalog_hukum_category_unknown', 'Catalog hukum references an unknown category.', ['hukum_id' => $hukum['id']]);
            }
            $hukumIds[$hukum['id']] = true;
        }

        $rules = [];
        $statuses = [];
        foreach ($catalog['rules'] as $rule) {
            if (! is_array($rule) || ! is_string($rule['id'] ?? null) || ! is_string($rule['status'] ?? null) || ! is_string($rule['hukum'] ?? null)) {
                $this->addError($result, 'catalog', 'catalog_rule_invalid', 'Rule entry is missing required id, status, or hukum fields.');

                continue;
            }
            if (isset($rules[$rule['id']])) {
                $this->addError($result, 'catalog', 'duplicate_rule_id', 'Rule catalog contains a duplicate Rule ID.', ['rule_id' => $rule['id']]);

                continue;
            }
            if (! isset($hukumIds[$rule['hukum']])) {
                $this->addError($result, 'catalog', 'catalog_rule_hukum_unknown', 'Catalog rule references an unknown hukum.', ['rule_id' => $rule['id']]);
            }
            if (! in_array($rule['status'], ['stable', 'disabled', 'disputed'], true)) {
                $this->addError($result, 'catalog', 'catalog_rule_status_unknown', 'Catalog rule has an unknown status.', ['rule_id' => $rule['id']]);
            }
            $rules[$rule['id']] = $rule;
            $statuses[$rule['status']] = ($statuses[$rule['status']] ?? 0) + 1;
        }

        $result['catalog']['rule_status_counts'] = $statuses;
        if (count($rules) !== count($catalog['rules'])) {
            $this->addError($result, 'catalog', 'catalog_rule_index_incomplete', 'Not all catalog rules could be indexed.');
        }

        return $rules;
    }

    private function validatePilot(array $pilot, array $quran, array $rules, array &$result, bool $quranSourceValid, bool $catalogSourceValid, array &$candidateRecords): void
    {
        if (! isset($pilot['groups']) || ! is_array($pilot['groups'])) {
            $this->addError($result, 'pilot', 'pilot_structure_invalid', 'Pilot JSON is missing its groups array.');

            return;
        }
        if ($quranSourceValid && ($pilot['source']['sha256'] ?? null) !== ($result['sources']['quran']['sha256'] ?? null)) {
            $this->addError($result, 'pilot', 'pilot_quran_identity_mismatch', 'Pilot source hash does not match the verified Tanzil source hash.');
        }
        if (($pilot['annotation_source']['riwayah'] ?? null) !== 'hafs-an-asim') {
            $this->addError($result, 'pilot', 'unsupported_reading_profile', 'Pilot annotation reading profile is not the approved Hafs an Asim profile.');
        }
        if (($pilot['source']['edition_id'] ?? null) !== 'tanzil-uthmani-local-hash-6933e133dd56') {
            $this->addError($result, 'pilot', 'unsupported_quran_edition', 'Pilot Quran edition identifier does not match the frozen Tanzil edition.');
        }
        if (($pilot['candidate_generation']['candidate_count'] ?? null) !== 118) {
            $this->addError($result, 'pilot', 'pilot_candidate_metadata_mismatch', 'Pilot candidate metadata does not state the pinned 118-record count.');
        }
        if (($pilot['pilot_scope']['expected_ayah_count'] ?? null) !== 32 || ($pilot['pilot_scope']['actual_ayah_count'] ?? null) !== 32) {
            $this->addError($result, 'pilot', 'pilot_ayah_metadata_mismatch', 'Pilot scope metadata does not state the pinned 32-ayah count.');
        }
        if (($pilot['pilot_scope']['surah_numbers'] ?? null) !== [108, 109, 110, 111, 112, 113, 114]) {
            $this->addError($result, 'pilot', 'pilot_surah_metadata_mismatch', 'Pilot scope metadata does not match the frozen Surahs 108–114 list.');
        }
        $pilotMetadataValid = ($pilot['candidate_generation']['candidate_count'] ?? null) === 118
            && ($pilot['pilot_scope']['expected_ayah_count'] ?? null) === 32
            && ($pilot['pilot_scope']['actual_ayah_count'] ?? null) === 32
            && ($pilot['pilot_scope']['surah_numbers'] ?? null) === [108, 109, 110, 111, 112, 113, 114];
        $identityProfileValid = $quranSourceValid
            && $catalogSourceValid
            && $pilotMetadataValid
            && ($pilot['source']['sha256'] ?? null) === ($result['sources']['quran']['sha256'] ?? null)
            && ($pilot['source']['edition_id'] ?? null) === 'tanzil-uthmani-local-hash-6933e133dd56'
            && ($pilot['annotation_source']['riwayah'] ?? null) === 'hafs-an-asim';

        $candidateIds = [];
        $references = [];
        $occurrenceIdentities = [];
        $decisionCounts = [];
        $reviewStatusCounts = [];
        $referencedRuleStatuses = [];
        $excludedCounts = [];
        $eligibleCount = 0;
        $candidateCount = 0;
        $verseCount = 0;
        $candidateInvalid = false;

        foreach ($pilot['groups'] as $group) {
            if (! is_array($group) || ! is_int($group['surah_number'] ?? null) || ! is_array($group['ayahs'] ?? null)) {
                $this->addError($result, 'pilot', 'pilot_group_invalid', 'Pilot group is missing a valid surah number or ayah list.');
                $candidateInvalid = true;

                continue;
            }
            $surah = $group['surah_number'];
            if ($surah < 108 || $surah > 114) {
                $this->addError($result, 'pilot', 'outside_pilot_scope', 'Pilot group is outside surahs 108–114.', ['surah_number' => $surah]);
                $candidateInvalid = true;
            }

            foreach ($group['ayahs'] as $ayah) {
                if (! is_array($ayah) || ! is_int($ayah['ayah_number'] ?? null) || ! is_string($ayah['text_uthmani'] ?? null) || ! is_array($ayah['candidates'] ?? null)) {
                    $this->addError($result, 'pilot', 'pilot_ayah_invalid', 'Pilot ayah is missing a valid number, exact text, or candidate list.', ['surah_number' => $surah]);
                    $candidateInvalid = true;

                    continue;
                }
                $ayahNumber = $ayah['ayah_number'];
                $reference = "{$surah}:{$ayahNumber}";
                if (isset($references[$reference])) {
                    $this->addError($result, 'pilot', 'duplicate_pilot_verse', 'Pilot contains a duplicate surah/ayah record.', ['reference' => $reference]);
                    $candidateInvalid = true;
                }
                $references[$reference] = true;
                $verseCount++;

                $exactVerse = $quran[$reference]['text_uthmani'] ?? null;
                if ($quranSourceValid && $exactVerse === null) {
                    $this->addError($result, 'pilot', 'pilot_verse_missing_in_tanzil', 'Pilot references a verse absent from the verified Tanzil source.', ['reference' => $reference]);
                    $candidateInvalid = true;
                } elseif ($quranSourceValid && $exactVerse !== $ayah['text_uthmani']) {
                    $this->addError($result, 'pilot', 'pilot_verse_text_mismatch', 'Pilot ayah text does not exactly match the verified Tanzil source.', ['reference' => $reference]);
                    $candidateInvalid = true;
                }

                foreach ($ayah['candidates'] as $candidate) {
                    $candidateCount++;
                    $candidateOk = true;
                    if (! is_array($candidate)) {
                        $this->addError($result, 'pilot', 'candidate_invalid', 'Pilot candidate must be an object.', ['reference' => $reference]);
                        $candidateInvalid = true;

                        continue;
                    }

                    $id = $candidate['candidate_id'] ?? null;
                    if (! is_string($id) || $id === '') {
                        $this->addError($result, 'pilot', 'candidate_id_invalid', 'Candidate ID must be a non-empty string.', ['reference' => $reference]);
                        $candidateOk = false;
                    } elseif (isset($candidateIds[$id])) {
                        $this->addError($result, 'pilot', 'duplicate_candidate_id', 'Pilot contains a duplicate opaque Candidate ID.', ['candidate_id' => $id]);
                        $candidateOk = false;
                    } else {
                        $candidateIds[$id] = true;
                    }

                    $decision = $candidate['reviewer_decision'] ?? null;
                    if (! in_array($decision, ['suitable', 'unsuitable', null], true)) {
                        $this->addError($result, 'pilot', 'reviewer_decision_invalid', 'Candidate reviewer decision is not recognized.', ['candidate_id' => $id]);
                        $candidateOk = false;
                    }
                    $decisionKey = $decision ?? 'null';
                    $decisionCounts[$decisionKey] = ($decisionCounts[$decisionKey] ?? 0) + 1;

                    $reviewStatus = $candidate['review_status'] ?? null;
                    if (! is_string($reviewStatus) || $reviewStatus !== 'pending_review') {
                        $this->addError($result, 'pilot', 'review_status_invalid', 'Candidate review status must match the pinned Pilot value pending_review.', ['candidate_id' => $id]);
                        $candidateOk = false;
                    } else {
                        $reviewStatusCounts[$reviewStatus] = ($reviewStatusCounts[$reviewStatus] ?? 0) + 1;
                    }

                    $ruleId = $candidate['rule_id'] ?? null;
                    $rule = is_string($ruleId) ? ($rules[$ruleId] ?? null) : null;
                    if ($catalogSourceValid && $rule === null) {
                        $this->addError($result, 'pilot', 'unknown_rule_id', 'Candidate references a Rule ID absent from the verified catalog.', ['candidate_id' => $id, 'rule_id' => $ruleId]);
                        $candidateOk = false;
                    }
                    $ruleStatus = is_array($rule) ? ($rule['status'] ?? 'unknown') : 'unknown';
                    $referencedRuleStatuses[$ruleStatus] = ($referencedRuleStatuses[$ruleStatus] ?? 0) + 1;

                    $span = $candidate['span'] ?? null;
                    $target = $candidate['target_text'] ?? null;
                    $word = $candidate['word_text'] ?? null;
                    $context = $candidate['context_text'] ?? null;
                    if (! is_array($span) || ! is_int($span['start_code_point'] ?? null) || ! is_int($span['end_code_point'] ?? null) || ! is_string($target) || $target === '' || ! is_string($word) || $word === '' || ($span['indexing'] ?? null) !== 'zero-based Unicode code points; end-exclusive' || ($span['text'] ?? null) !== $target || ! is_string($context) || ! is_string($candidate['explanation_status'] ?? null) || ! is_string($candidate['detection_method'] ?? null) || ! is_array($candidate['provenance'] ?? null)) {
                        $this->addError($result, 'pilot', 'candidate_span_fields_invalid', 'Candidate must have word_text, target_text, and integer code-point span fields.', ['candidate_id' => $id]);
                        $candidateOk = false;
                    } else {
                        if ($context !== $ayah['text_uthmani']) {
                            $this->addError($result, 'pilot', 'candidate_context_mismatch', 'Candidate context_text does not equal its exact Pilot ayah text.', ['candidate_id' => $id]);
                            $candidateOk = false;
                        }
                        $start = $span['start_code_point'];
                        $end = $span['end_code_point'];
                        if ($start < 0 || $end <= $start) {
                            $this->addError($result, 'pilot', 'candidate_span_range_invalid', 'Candidate span is negative, empty, or reversed.', ['candidate_id' => $id]);
                            $candidateOk = false;
                        } elseif ($quranSourceValid && $exactVerse !== null) {
                            $verseLength = mb_strlen($exactVerse, 'UTF-8');
                            if ($end > $verseLength) {
                                $this->addError($result, 'pilot', 'candidate_span_out_of_range', 'Candidate span exceeds its exact Tanzil ayah text.', ['candidate_id' => $id, 'verse_code_point_length' => $verseLength]);
                                $candidateOk = false;
                            } else {
                                $slice = self::sliceCodePoints($exactVerse, $start, $end);
                                if ($slice !== $target) {
                                    $this->addError($result, 'pilot', 'candidate_target_mismatch', 'Candidate target_text does not equal the exact Tanzil code-point slice.', ['candidate_id' => $id]);
                                    $candidateOk = false;
                                }
                                if (! $this->wordContainsTargetStart($exactVerse, $word, $start)) {
                                    $this->addError($result, 'pilot', 'candidate_word_association_invalid', 'Candidate target start is not located within an exact occurrence of word_text.', ['candidate_id' => $id]);
                                    $candidateOk = false;
                                }
                            }
                        }

                        if (is_string($ruleId)) {
                            $identity = $reference.'|'.$ruleId.'|'.($span['start_code_point'] ?? '').'|'.($span['end_code_point'] ?? '');
                            if (isset($occurrenceIdentities[$identity])) {
                                $this->addError($result, 'pilot', 'duplicate_occurrence_identity', 'Pilot contains an exact duplicate rule occurrence; legitimate overlapping spans remain allowed.', ['candidate_id' => $id]);
                                $candidateOk = false;
                            }
                            $occurrenceIdentities[$identity] = true;
                        }
                    }

                    if (! $candidateOk) {
                        $candidateInvalid = true;
                    }

                    $exclusionReasons = [];
                    if (! $candidateOk) {
                        $exclusionReasons[] = 'structural_integrity';
                    }
                    if ($decision !== 'suitable') {
                        $exclusionReasons[] = $decision === 'unsuitable' ? 'reviewer_unsuitable' : 'reviewer_decision_missing_or_unknown';
                    }
                    if (! is_array($rule)) {
                        $exclusionReasons[] = 'unknown_rule';
                    } elseif ($ruleStatus !== 'stable') {
                        $exclusionReasons[] = 'rule_status_not_stable';
                    }
                    if (! $identityProfileValid) {
                        $exclusionReasons[] = 'source_identity_or_profile_mismatch';
                    }
                    if ($exclusionReasons === []) {
                        $eligibleCount++;
                    } else {
                        foreach (array_unique($exclusionReasons) as $reason) {
                            $excludedCounts[$reason] = ($excludedCounts[$reason] ?? 0) + 1;
                        }
                    }

                    if (is_string($id) && $id !== '') {
                        $candidateRecords[$id] = array_merge($candidate, [
                            'surah_number' => $surah,
                            'surah_name' => $group['surah_name'] ?? null,
                            'ayah_number' => $ayahNumber,
                            'rule' => $rule,
                            'potentially_eligible' => $exclusionReasons === [],
                            'exclusion_reasons' => array_values(array_unique($exclusionReasons)),
                        ]);
                    }
                }
            }
        }

        $result['pilot']['verse_count'] = $verseCount;
        $result['pilot']['candidate_count'] = $candidateCount;
        $result['pilot']['decision_counts'] = $decisionCounts;
        $result['pilot']['review_status_counts'] = $reviewStatusCounts;
        $result['catalog']['referenced_rule_status_counts'] = $referencedRuleStatuses;
        $result['eligibility'] = ['eligible_count' => $eligibleCount, 'excluded_counts' => $excludedCounts];

        if ($verseCount !== 32) {
            $this->addError($result, 'pilot', 'unexpected_pilot_verse_count', 'Pilot must contain the pinned 32 ayahs.', ['actual' => $verseCount]);
        }
        if ($candidateCount !== 118) {
            $this->addError($result, 'pilot', 'unexpected_candidate_count', 'Pilot must contain the pinned 118 candidate occurrences.', ['actual' => $candidateCount]);
        }
        if (array_diff(array_keys($references), $this->expectedPilotReferences()) !== [] || array_diff($this->expectedPilotReferences(), array_keys($references)) !== []) {
            $this->addError($result, 'pilot', 'pilot_scope_reference_mismatch', 'Pilot verse references do not match the frozen Surahs 108–114 scope.');
        }
        $pilotHasErrors = count(array_filter($result['errors'], static fn (array $error): bool => ($error['source'] ?? null) === 'pilot')) > 0;
        if ($candidateInvalid || $pilotHasErrors) {
            $result['pilot']['ruling_snapshot_valid'] = false;
        } else {
            $result['pilot']['ruling_snapshot_valid'] = $quranSourceValid && $catalogSourceValid;
        }
    }

    private function wordContainsTargetStart(string $verseText, string $wordText, int $targetStart): bool
    {
        $searchOffset = 0;
        $verseLength = mb_strlen($verseText, 'UTF-8');
        $wordLength = mb_strlen($wordText, 'UTF-8');
        while (($position = mb_strpos($verseText, $wordText, $searchOffset, 'UTF-8')) !== false) {
            if ($targetStart >= $position && $targetStart < $position + $wordLength) {
                return true;
            }
            $searchOffset = $position + max(1, $wordLength);
            if ($searchOffset >= $verseLength) {
                break;
            }
        }

        return false;
    }

    private function expectedPilotReferences(): array
    {
        $counts = [108 => 3, 109 => 6, 110 => 3, 111 => 5, 112 => 4, 113 => 5, 114 => 6];
        $references = [];
        foreach ($counts as $surah => $ayahCount) {
            for ($ayah = 1; $ayah <= $ayahCount; $ayah++) {
                $references[] = "{$surah}:{$ayah}";
            }
        }

        return $references;
    }

    private function sourceError(array &$result, string $source, string $code, string $message, array $details = []): void
    {
        $result['sources'][$source] = ['status' => 'invalid', 'code' => $code];
        $this->addError($result, $source, $code, $message, $details);
    }

    private function addError(array &$result, string $source, string $code, string $message, array $details = []): void
    {
        $result['errors'][] = array_merge(['source' => $source, 'code' => $code, 'message' => $message], $details);
    }
}
