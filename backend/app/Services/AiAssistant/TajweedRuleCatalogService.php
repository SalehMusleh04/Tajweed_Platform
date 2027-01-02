<?php

namespace App\Services\AiAssistant;

use App\Services\AiKnowledge\KnowledgeSnapshot;

/** Builds bounded educational summaries from the integrity-validated Rule Catalog. */
final class TajweedRuleCatalogService
{
    private const ENGLISH_NAMES = [
        'ikhfa-haqiqi-noon' => 'ikhfa haqiqi of nūn sākinah',
        'ikhfa-haqiqi-tanween' => 'ikhfa haqiqi of tanween',
        'ikhfa-shafawi-meem' => 'ikhfa shafawi of the sākin meem',
        'izhar-halqi-noon' => 'izhar halqi of nūn sākinah',
        'izhar-halqi-tanween' => 'izhar halqi of tanween',
        'idgham-bi-ghunnah-noon' => 'idgham with ghunnah for nūn sākinah',
        'idgham-bi-ghunnah-tanween' => 'idgham with ghunnah for tanween',
        'idgham-bila-ghunnah-noon' => 'idgham without ghunnah for nūn sākinah',
        'idgham-bila-ghunnah-tanween' => 'idgham without ghunnah for tanween',
        'iqlab-noon' => 'iqlab of nūn sākinah',
        'iqlab-tanween' => 'iqlab of tanween',
        'noon-mushaddadah' => 'ghunnah on a doubled nūn',
        'meem-mushaddadah' => 'ghunnah on a doubled meem',
        'madd-tabee-kalimi' => 'natural madd in a word',
        'madd-munfasil' => 'separate madd (madd munfasil)',
        'madd-muttasil' => 'connected madd (madd muttasil)',
        'madd-iwad' => 'madd al-iwad',
        'madd-silah-sughra' => 'minor madd al-silah',
        'qalqalah-sughra' => 'minor qalqalah',
        'qalqalah-kubra' => 'major qalqalah',
        'qalqalah-mutatarrifa' => 'qalqalah on a word-final qalqalah letter',
        'tafkheem-rank-1-jazari' => 'first tafkheem rank in the al-Jazari classification',
        'tafkheem-rank-2-jazari' => 'second tafkheem rank in the al-Jazari classification',
        'tafkheem-rank-3-jazari' => 'third tafkheem rank in the al-Jazari classification',
        'tafkheem-rank-4-jazari' => 'fourth tafkheem rank in the al-Jazari classification',
        'tafkheem-rank-5-relative-jazari' => 'fifth relative tafkheem rank in the al-Jazari classification',
        'always-tarqeeq' => 'consistent tarqeeq',
        'raa-tafkheem' => 'tafkheem of raa',
        'raa-tarqeeq' => 'tarqeeq of raa',
        'raa-either-permissible' => 'the cataloged raa alternatives',
        'lam-jalalah-tafkheem' => 'tafkheem of the lam in the name Allah',
        'lam-jalalah-tarqeeq' => 'tarqeeq of the lam in the name Allah',
        'alef-tafkheem' => 'tafkheem of alif',
        'alef-tarqeeq' => 'tarqeeq of alif',
    ];

    public function __construct(private readonly KnowledgeSnapshot $snapshot) {}

    public function displayName(string $ruleId, string $locale): ?string
    {
        $rule = $this->snapshot->retrievalData()['rules'][$ruleId] ?? null;
        if (! is_array($rule)) {
            return null;
        }
        $hukumId = (string) ($rule['hukum'] ?? '');
        if ($locale === 'en') {
            return self::ENGLISH_NAMES[$hukumId] ?? ($rule['label']['en'] ?? 'a stable rule from the local catalog');
        }
        foreach (($this->snapshot->retrievalData()['catalog']['hukums'] ?? []) as $hukum) {
            if (($hukum['id'] ?? null) === $hukumId && is_string($hukum['label']['ar'] ?? null)) {
                return $hukum['label']['ar'];
            }
        }

        return is_string($rule['label']['ar'] ?? null) ? $rule['label']['ar'] : null;
    }

    /** Return a catalog-backed answer for a general rule question, or null when it cannot be safely classified. */
    public function answer(string $question, string $locale): ?array
    {
        $family = $this->familyFor($question);
        if ($family === null) {
            return null;
        }

        $data = $this->snapshot->retrievalData();
        $catalog = $data['catalog'] ?? null;
        if (! is_array($catalog)) {
            return null;
        }

        $explicitLetterRule = $this->explicitNoonLetterRule($question, $data);
        if ($explicitLetterRule !== null) {
            return $this->answerExplicitNoonLetterRule($explicitLetterRule, $locale, $data);
        }
        $explicitFollowingLetterRule = $this->explicitFollowingLetterRule($question, $data);
        if ($explicitFollowingLetterRule !== null) {
            return $this->answerExplicitFollowingLetterRule($explicitFollowingLetterRule, $locale, $data);
        }
        $maddComparison = $this->maddComparison($question, $locale, $data);
        if ($maddComparison !== null) {
            return $maddComparison;
        }
        $specificMadd = $this->specificMaddRule($question, $data);
        if ($specificMadd !== null) {
            return $this->answerSpecificMaddRule($specificMadd, $locale, $data);
        }

        if ($family === 'overview') {
            $message = $locale === 'ar'
                ? 'لا يتضمن مصدر المعرفة المعتمد تعريفاً مستقلاً للتجويد، لذلك لا أضيف تعريفاً غير موثق. أستطيع شرح حكم محدد من قاعدة الأحكام المحلية.'
                : 'The approved local knowledge does not contain a standalone definition of Tajweed, so I will not add an unsupported definition. I can explain a specific rule from the local catalog.';

            return [
                'body' => ['schema_version' => 'assistant-response-v1', 'status' => 'knowledge_unavailable', 'locale' => $locale, 'answer' => $message, 'evidence_ids' => [], 'claims' => [], 'limitations' => ['no_standalone_definition_in_approved_local_knowledge']],
                'evidence' => ['schema_version' => 'evidence-package-v1', 'snapshot_identity' => $data['identity'], 'items' => [], 'limitations' => []],
                'charge' => false,
                'context_state' => [],
            ];
        }

        $hukums = [];
        foreach (($catalog['hukums'] ?? []) as $hukum) {
            if (is_array($hukum) && is_string($hukum['id'] ?? null)) {
                $hukums[$hukum['id']] = $hukum;
            }
        }

        $rules = array_filter($data['rules'] ?? [], fn (array $rule): bool => ($rule['status'] ?? null) === 'stable' && $this->ruleBelongsToFamily($rule, $family)
        );
        if ($rules === []) {
            return null;
        }

        $allowedHukums = $this->representativeHukums($family);
        $byHukum = [];
        foreach ($rules as $rule) {
            $hukumId = $rule['hukum'] ?? null;
            if (is_string($hukumId) && isset($hukums[$hukumId]) && ($allowedHukums === [] || in_array($hukumId, $allowedHukums, true))) {
                $byHukum[$hukumId] ??= ['hukum' => $hukums[$hukumId], 'rule' => $rule];
            }
        }
        if ($byHukum === []) {
            return null;
        }

        $entries = [];
        foreach ($byHukum as $hukumId => $item) {
            $arabicName = $item['hukum']['label']['ar'] ?? null;
            $name = $locale === 'ar'
                ? (is_string($arabicName) ? $arabicName : 'حكم تجويدي موثق')
                : (self::ENGLISH_NAMES[$hukumId] ?? 'a rule recorded in the local Tajweed catalog');
            $condition = $item['rule']['label']['ar'] ?? $item['rule']['case'] ?? null;
            $englishCondition = $this->englishCondition($hukumId, $family);
            $entries[] = [
                'evidence_id' => 'catalog:'.$item['rule']['id'],
                'kind' => 'rule_catalog_entry',
                'rule_id' => $item['rule']['id'],
                'hukum_id' => $hukumId,
                'rule_name' => $name,
                'condition' => is_string($condition) ? $condition : null,
                'english_condition' => $englishCondition,
                'status' => $item['rule']['status'],
            ];
        }

        $names = array_values(array_unique(array_column($entries, 'rule_name')));
        $conditions = array_values(array_unique(array_filter(array_map(
            static fn (array $entry): ?string => $locale === 'ar' ? $entry['condition'] : $entry['english_condition'],
            $entries,
        ))));
        $answer = $this->render($family, $names, $conditions, $locale);
        $evidenceIds = array_column($entries, 'evidence_id');
        $claims = array_map(static fn (array $entry): array => [
            'type' => 'rule_catalog',
            'evidence_id' => $entry['evidence_id'],
            'rule_id' => $entry['rule_id'],
            'rule_name' => $entry['rule_name'],
            'condition' => $locale === 'ar' ? $entry['condition'] : $entry['english_condition'],
            'status' => $entry['status'],
        ], $entries);
        $evidence = ['schema_version' => 'evidence-package-v1', 'snapshot_identity' => $data['identity'], 'items' => $entries, 'limitations' => []];

        return [
            'body' => [
                'schema_version' => 'assistant-response-v1',
                'status' => 'answered',
                'locale' => $locale,
                'answer' => $answer,
                'evidence_ids' => $evidenceIds,
                'claims' => $claims,
                'limitations' => [],
            ],
            'evidence' => $evidence,
            'charge' => true,
            'context_state' => [],
        ];
    }

    private function specificMaddRule(string $question, array $data): ?array
    {
        if (preg_match('/(?:المد\s+(?:الجائز\s+)?المنفصل|مد\s+منفصل|madd\s+(?:al[- ]?)?munfasil|separate\s+madd)/iu', $question) !== 1) {
            return null;
        }

        foreach (($data['rules'] ?? []) as $rule) {
            if (($rule['id'] ?? null) === 'madd-munfasil.1' && ($rule['status'] ?? null) === 'stable') {
                return $rule;
            }
        }

        return null;
    }

    private function answerSpecificMaddRule(array $rule, string $locale, array $data): array
    {
        $ruleId = (string) $rule['id'];
        $name = $this->displayName($ruleId, $locale) ?? ($locale === 'ar' ? 'المد المنفصل' : 'madd munfasil');
        $condition = $rule['label'][$locale] ?? $rule['label']['ar'] ?? null;
        $answer = $locale === 'ar'
            ? $name.'؛ يكون حرف المد في آخر كلمة والهمزة في أول الكلمة التالية. يُمد عند الوصل 4 أو 5 حركات وفق رواية حفص من طريق الشاطبية، وعند الوقف على الكلمة الأولى لا يجري حكم المد المنفصل بين الكلمتين.'
            : 'Madd munfasil occurs when a madd letter is at the end of one word and hamzah begins the next. In Hafs through al-Shatibiyyah, it is lengthened 4 or 5 counts when connected; stopping on the first word removes this cross-word ruling.';
        $evidenceId = 'catalog:'.$ruleId;
        $item = [
            'evidence_id' => $evidenceId,
            'kind' => 'rule_catalog_entry',
            'rule_id' => $ruleId,
            'hukum_id' => $rule['hukum'] ?? null,
            'rule_name' => $name,
            'condition' => is_string($condition) ? $condition : null,
            'status' => $rule['status'],
        ];

        return [
            'body' => [
                'schema_version' => 'assistant-response-v1',
                'status' => 'answered',
                'locale' => $locale,
                'answer' => $answer,
                'evidence_ids' => [$evidenceId],
                'claims' => [[
                    'type' => 'rule_catalog',
                    'evidence_id' => $evidenceId,
                    'rule_id' => $ruleId,
                    'rule_name' => $name,
                    'condition' => is_string($condition) ? $condition : null,
                    'status' => $rule['status'],
                ]],
                'limitations' => [],
            ],
            'evidence' => [
                'schema_version' => 'evidence-package-v1',
                'snapshot_identity' => $data['identity'],
                'items' => [$item],
                'limitations' => [],
            ],
            'charge' => true,
            'context_state' => [],
        ];
    }

    /** Resolve an explicitly named following letter against a stable Rule Catalog condition. */
    private function explicitNoonLetterRule(string $question, array $data): ?array
    {
        $asksAboutNoonSakinah = preg_match('/(?:nun|noon)\s+sakin(?:ah)?|(?:النون|نون)\s+ال?ساكنة/iu', $question) === 1;
        $asksAboutSheen = preg_match('/(?:قبل|بعد)\s+(?:حرف\s+)?(?:ال)?شين|(?:before|followed by)\s+(?:the\s+)?sheen\b/iu', $question) === 1;
        if (! $asksAboutNoonSakinah || ! $asksAboutSheen) {
            return null;
        }

        $matches = [];
        foreach (($data['rules'] ?? []) as $rule) {
            if (($rule['status'] ?? null) !== 'stable'
                || ($rule['hukum'] ?? null) !== 'ikhfa-haqiqi-noon'
                || ! is_string($rule['case'] ?? null)
                || ! str_contains($rule['case'], 'نْ + [')
                || ! str_contains($rule['case'], 'ش')) {
                continue;
            }

            return $rule;
        }

        return null;
    }

    private function answerExplicitNoonLetterRule(array $rule, string $locale, array $data): array
    {
        $hukum = null;
        foreach (($data['catalog']['hukums'] ?? []) as $item) {
            if (($item['id'] ?? null) === ($rule['hukum'] ?? null)) {
                $hukum = $item;
                break;
            }
        }

        $name = $locale === 'ar'
            ? ($hukum['label']['ar'] ?? null)
            : 'ikhfa haqiqi for nun sakinah';
        if (! is_string($name) || $name === '') {
            return null;
        }

        $answer = $locale === 'ar'
            ? $name.'؛ لأن الشين من حروف الإخفاء الحقيقي للنون الساكنة.'
            : 'The ruling is ikhfa haqiqi: the approved catalog lists sheen as a following letter that triggers it for nun sakinah.';
        $entry = [
            'evidence_id' => 'catalog:'.$rule['id'],
            'kind' => 'rule_catalog_entry',
            'rule_id' => $rule['id'],
            'hukum_id' => $rule['hukum'],
            'rule_name' => $name,
            'condition' => $rule['label']['ar'] ?? $rule['case'],
            'status' => 'stable',
        ];

        return [
            'body' => [
                'schema_version' => 'assistant-response-v1',
                'status' => 'answered',
                'locale' => $locale,
                'answer' => $answer,
                'evidence_ids' => [$entry['evidence_id']],
                'claims' => [[
                    'type' => 'rule_catalog',
                    'evidence_id' => $entry['evidence_id'],
                    'rule_id' => $entry['rule_id'],
                    'rule_name' => $name,
                    'condition' => $locale === 'ar' ? $entry['condition'] : $answer,
                    'status' => 'stable',
                ]],
                'limitations' => [],
            ],
            'evidence' => [
                'schema_version' => 'evidence-package-v1',
                'snapshot_identity' => $data['identity'],
                'items' => [$entry],
                'limitations' => [],
            ],
            'charge' => true,
            'context_state' => [],
        ];
    }

    /** Resolve an explicitly named source type and following letter from stable catalog conditions. */
    private function explicitFollowingLetterRule(string $question, array $data): ?array
    {
        $isTanween = preg_match('/(?:تنوين|tanween)/iu', $question) === 1;
        $isNoon = preg_match('/(?:نون|نّ|nun|noon)/iu', $question) === 1;
        if ($isTanween === $isNoon || preg_match('/(?:قبل|بعد|before|followed by)/iu', $question) !== 1) {
            return null;
        }

        $letterNames = [
            'همزة' => 'ء', 'الف' => 'ا', 'ألف' => 'ا', 'باء' => 'ب', 'تاء' => 'ت', 'ثاء' => 'ث',
            'جيم' => 'ج', 'حاء' => 'ح', 'خاء' => 'خ', 'دال' => 'د', 'ذال' => 'ذ', 'راء' => 'ر',
            'زاي' => 'ز', 'سين' => 'س', 'شين' => 'ش', 'صاد' => 'ص', 'ضاد' => 'ض', 'طاء' => 'ط',
            'ظاء' => 'ظ', 'عين' => 'ع', 'غين' => 'غ', 'فاء' => 'ف', 'قاف' => 'ق', 'كاف' => 'ك',
            'لام' => 'ل', 'ميم' => 'م', 'نون' => 'ن', 'هاء' => 'ه', 'واو' => 'و', 'ياء' => 'ي',
            'hamzah' => 'ء', 'alif' => 'ا', 'ba' => 'ب', 'ta' => 'ت', 'tha' => 'ث', 'jeem' => 'ج',
            'haa' => 'ح', 'khaa' => 'خ', 'dal' => 'د', 'dhal' => 'ذ', 'ra' => 'ر', 'zay' => 'ز',
            'seen' => 'س', 'sheen' => 'ش', 'saad' => 'ص', 'daad' => 'ض', 'taa' => 'ط', 'thaa' => 'ظ',
            'ayn' => 'ع', 'ghayn' => 'غ', 'fa' => 'ف', 'qaf' => 'ق', 'kaf' => 'ك', 'lam' => 'ل',
            'meem' => 'م', 'noon' => 'ن', 'ha' => 'ه', 'waw' => 'و', 'ya' => 'ي',
        ];
        $letter = null;
        foreach ($letterNames as $name => $value) {
            if (preg_match('/(?:قبل|بعد|before|followed by)\s+(?:حرف\s+)?(?:ال)?'.preg_quote($name, '/').'(?:\b|\s|[؟?!])/iu', $question) === 1
                || preg_match('/(?:before|followed by)\s+(?:the\s+)?'.preg_quote($name, '/').'(?:\b|\s|[؟?!])/iu', $question) === 1) {
                $letter = $value;
                break;
            }
        }
        if ($letter === null) {
            return null;
        }

        foreach (($data['rules'] ?? []) as $rule) {
            if (($rule['status'] ?? null) !== 'stable' || ! is_string($rule['case'] ?? null)
                || (($isTanween && ! str_contains((string) ($rule['hukum'] ?? ''), 'tanween'))
                    || ($isNoon && ! str_contains((string) ($rule['hukum'] ?? ''), 'noon')))) {
                continue;
            }
            if (preg_match('/\+\s*\[([^\]]+)\]/u', $rule['case'], $condition) !== 1
                || ! str_contains($condition[1], $letter)) {
                continue;
            }

            $matches[] = $rule;
        }

        if ($matches === []) {
            return null;
        }

        return ['rule' => $matches[0], 'rules' => $matches, 'letter' => $letter, 'source_type' => $isTanween ? 'tanween' : 'noon'];
    }

    private function answerExplicitFollowingLetterRule(array $match, string $locale, array $data): array
    {
        $rule = $match['rule'];
        $hukum = null;
        foreach (($data['catalog']['hukums'] ?? []) as $item) {
            if (($item['id'] ?? null) === ($rule['hukum'] ?? null)) {
                $hukum = $item;
                break;
            }
        }
        $name = $locale === 'ar' ? ($hukum['label']['ar'] ?? null) : (self::ENGLISH_NAMES[$rule['hukum']] ?? null);
        if (! is_string($name) || $name === '') {
            return null;
        }
        $source = $match['source_type'] === 'tanween'
            ? ($locale === 'ar' ? 'التنوين' : 'tanween')
            : ($locale === 'ar' ? 'النون الساكنة' : 'nūn sākinah');
        $letter = $match['letter'];
        $answer = $locale === 'ar'
            ? 'الحكم هو '.$name.'؛ لأن '.$source.' جاء بعدها حرف «'.$letter.'»، وهو ضمن الحروف التي يحددها المصدر المعتمد لهذا الحكم.'
            : 'The ruling is '.$name.'. The approved catalog lists the following letter “'.$letter.'” for this condition.';
        $entries = array_map(static fn (array $matchedRule): array => [
            'evidence_id' => 'catalog:'.$matchedRule['id'], 'kind' => 'rule_catalog_entry', 'rule_id' => $matchedRule['id'],
            'hukum_id' => $matchedRule['hukum'], 'rule_name' => $name,
            'condition' => $matchedRule['label']['ar'] ?? $matchedRule['case'], 'status' => 'stable',
        ], $match['rules'] ?? [$rule]);
        $claims = array_map(static fn (array $entry): array => [
            'type' => 'rule_catalog', 'evidence_id' => $entry['evidence_id'], 'rule_id' => $entry['rule_id'],
            'rule_name' => $entry['rule_name'], 'condition' => $entry['condition'], 'status' => 'stable',
        ], $entries);
        $evidenceIds = array_column($entries, 'evidence_id');

        return [
            'body' => ['schema_version' => 'assistant-response-v1', 'status' => 'answered', 'locale' => $locale,
                'answer' => $answer, 'evidence_ids' => $evidenceIds, 'claims' => $claims, 'limitations' => []],
            'evidence' => ['schema_version' => 'evidence-package-v1', 'snapshot_identity' => $data['identity'], 'items' => $entries, 'limitations' => []],
            'charge' => true,
            'context_state' => [],
        ];
    }

    private function maddComparison(string $question, string $locale, array $data): ?array
    {
        $natural = preg_match('/(?:المد\s+الطبيعي|الطبيعي|madd\s+tabee|natural\s+madd)/iu', $question) === 1;
        $separate = preg_match('/(?:المد\s+المنفصل|المنفصل|madd\s+munfasil|separate\s+madd)/iu', $question) === 1;
        $comparison = preg_match('/(?:الفرق|قارن|مختلف|difference|compare|versus|\bvs\b)/iu', $question) === 1;
        if (! $natural || ! $separate || ! $comparison) {
            return null;
        }

        $rulesByHukum = [];
        foreach (($data['rules'] ?? []) as $rule) {
            if (($rule['status'] ?? null) === 'stable' && in_array($rule['hukum'] ?? null, ['madd-tabee-kalimi', 'madd-munfasil'], true)
                && ($rule['needsReview'] ?? false) !== true) {
                $rulesByHukum[$rule['hukum']] ??= $rule;
            }
        }
        if (! isset($rulesByHukum['madd-tabee-kalimi'], $rulesByHukum['madd-munfasil'])) {
            return null;
        }

        $names = [
            'madd-tabee-kalimi' => $locale === 'ar' ? 'المد الطبيعي' : 'natural madd',
            'madd-munfasil' => $locale === 'ar' ? 'المد المنفصل' : 'separate madd (madd munfasil)',
        ];
        $answer = $locale === 'ar'
            ? 'المد الطبيعي يكون حرف المد فيه داخل الكلمة وفق شرطه. أما المد المنفصل فيكون حرف المد في آخر كلمة والهمزة في بداية الكلمة التالية. هذا هو الفرق في الموضع؛ ولا يحدد المدخل المعتمد هنا مقداراً عددياً أضيفه.'
            : 'Natural madd has its madd letter within the same word under the catalog condition. In separate madd, the madd letter is at the end of one word and hamzah begins the next. That is the positional distinction; these catalog entries do not specify a duration here.';
        $entries = [];
        foreach ($rulesByHukum as $hukumId => $rule) {
            $entries[] = [
                'evidence_id' => 'catalog:'.$rule['id'], 'kind' => 'rule_catalog_entry', 'rule_id' => $rule['id'],
                'hukum_id' => $hukumId, 'rule_name' => $names[$hukumId], 'condition' => $rule['label']['ar'] ?? $rule['case'],
                'status' => 'stable',
            ];
        }
        $claims = array_map(static fn (array $entry): array => [
            'type' => 'rule_catalog', 'evidence_id' => $entry['evidence_id'], 'rule_id' => $entry['rule_id'],
            'rule_name' => $entry['rule_name'], 'condition' => $entry['condition'], 'status' => $entry['status'],
        ], $entries);

        return [
            'body' => ['schema_version' => 'assistant-response-v1', 'status' => 'answered', 'locale' => $locale,
                'answer' => $answer, 'evidence_ids' => array_column($entries, 'evidence_id'), 'claims' => $claims, 'limitations' => []],
            'evidence' => ['schema_version' => 'evidence-package-v1', 'snapshot_identity' => $data['identity'], 'items' => $entries, 'limitations' => []],
            'charge' => true,
            'context_state' => [],
        ];
    }

    private function familyFor(string $question): ?string
    {
        $text = mb_strtolower($question, 'UTF-8');

        return match (true) {
            preg_match('/(?:إخفاء|اخفاء|الإخفاء|الاخفاء|ikhfa)/iu', $text) === 1 => 'ikhfa',
            preg_match('/(?:إظهار|اظهار|izhar)/iu', $text) === 1 => 'izhar',
            preg_match('/(?:إدغام|ادغام|idgham)/iu', $text) === 1 => 'idgham',
            preg_match('/(?:إقلاب|اقلاب|iqlab)/iu', $text) === 1 => 'iqlab',
            preg_match('/(?:الميم الساكنة|ميم ساكنة|meem sakin|meem sakinah)/iu', $text) === 1 => 'meem',
            preg_match('/(?:النون الساكنة|نون ساكنة|النون|نون|التنوين|tanween|noon sakin|noon sakinah)/iu', $text) === 1 => 'noon',
            preg_match('/(?:غنة|غنّة|ghunnah)/iu', $text) === 1 => 'ghunnah',
            preg_match('/(?:مد|المد|madd|elongation)/iu', $text) === 1 => 'madd',
            preg_match('/(?:قلقلة|qalqalah)/iu', $text) === 1 => 'qalqalah',
            preg_match('/(?:تفخيم|ترقيق|tafkheem|tarqeeq)/iu', $text) === 1 => 'tafkheem',
            preg_match('/(?:ما هو التجويد|ما معنى التجويد|شو يعني تجويد|what is tajweed|define tajweed)/iu', $text) === 1 => 'overview',
            default => null,
        };
    }

    private function ruleBelongsToFamily(array $rule, string $family): bool
    {
        $id = (string) ($rule['hukum'] ?? '').' '.(string) ($rule['id'] ?? '');

        return match ($family) {
            'ikhfa' => str_contains($id, 'ikhfa'),
            'izhar' => str_contains($id, 'izhar'),
            'idgham' => str_contains($id, 'idgham'),
            'iqlab' => str_contains($id, 'iqlab'),
            'meem' => str_contains($id, 'meem') || str_contains($id, 'shafawi'),
            'noon' => str_contains($id, 'noon') || str_contains($id, 'tanween'),
            'ghunnah' => str_contains($id, 'ghunnah') || str_contains($id, 'mushaddadah'),
            'madd' => str_contains($id, 'madd'),
            'qalqalah' => str_contains($id, 'qalqalah'),
            'tafkheem' => str_contains($id, 'tafkheem') || str_contains($id, 'tarqeeq') || str_contains($id, 'raa-') || str_contains($id, 'alef-') || str_contains($id, 'lam-jalalah'),
            'overview' => true,
            default => false,
        };
    }

    private function representativeHukums(string $family): array
    {
        return match ($family) {
            'ikhfa' => ['ikhfa-haqiqi-noon', 'ikhfa-haqiqi-tanween', 'ikhfa-shafawi-meem'],
            'izhar' => ['izhar-halqi-noon', 'izhar-halqi-tanween', 'izhar-mutlaq', 'izhar-shafawi-meem'],
            'idgham' => ['idgham-bi-ghunnah-noon', 'idgham-bi-ghunnah-tanween', 'idgham-bila-ghunnah-noon', 'idgham-bila-ghunnah-tanween', 'idgham-shafawi-meem'],
            'iqlab' => ['iqlab-noon', 'iqlab-tanween'],
            'meem' => ['ikhfa-shafawi-meem', 'idgham-shafawi-meem', 'izhar-shafawi-meem', 'meem-mushaddadah'],
            'noon' => ['izhar-halqi-noon', 'izhar-halqi-tanween', 'idgham-bi-ghunnah-noon', 'idgham-bi-ghunnah-tanween', 'idgham-bila-ghunnah-noon', 'idgham-bila-ghunnah-tanween', 'iqlab-noon', 'iqlab-tanween', 'ikhfa-haqiqi-noon', 'ikhfa-haqiqi-tanween'],
            'ghunnah' => ['noon-mushaddadah', 'meem-mushaddadah'],
            'madd' => ['madd-tabee-kalimi', 'madd-munfasil', 'madd-muttasil'],
            'qalqalah' => ['qalqalah-sughra', 'qalqalah-mutatarrifa', 'qalqalah-kubra'],
            default => [],
        };
    }

    private function englishCondition(string $hukumId, string $family): ?string
    {
        return match ($hukumId) {
            'ikhfa-haqiqi-noon' => 'The catalog records this for nūn sākinah; exact applicability depends on the following letter.',
            'ikhfa-haqiqi-tanween' => 'The catalog records this for tanween; exact applicability depends on the following letter.',
            'ikhfa-shafawi-meem' => 'The catalog records this for a sakin meem; exact applicability depends on the following letter.',
            'izhar-halqi-noon' => 'The catalog records this for nūn sākinah; exact applicability depends on the following letter.',
            'idgham-bi-ghunnah-noon' => 'The catalog records this for nūn sākinah with ghunnah; exact applicability depends on the following letter.',
            'idgham-bila-ghunnah-noon' => 'The catalog records this for nūn sākinah without ghunnah; exact applicability depends on the following letter.',
            'iqlab-noon' => 'The catalog records this for nūn sākinah; exact applicability depends on the following letter.',
            'noon-mushaddadah' => 'The catalog entry applies when the nūn is doubled.',
            'meem-mushaddadah' => 'The catalog entry applies when the meem is doubled.',
            default => $family === 'madd' ? 'The Rule Catalog records several distinct madd types; their conditions and durations are not interchangeable.' : null,
        };
    }

    private function render(string $family, array $names, array $conditions, string $locale): string
    {
        if ($locale === 'en') {
            return match ($family) {
                'madd' => 'Madd has different types, so its duration depends on the type and recitation context.',
                'overview' => 'I do not have a verified general definition of Tajweed to give.',
                default => implode(', ', $names).'. The exact ruling depends on the following letter.',
            };
        }

        return match ($family) {
            'madd' => 'المد أنواع، ومقداره يختلف حسب نوعه وسياق القراءة.',
            'overview' => 'لا تتوفر لديّ إجابة موثقة عن تعريف عام للتجويد.',
            default => implode('، ', $names).'. يختلف الحكم الدقيق حسب الحرف التالي.',
        };
    }
}
