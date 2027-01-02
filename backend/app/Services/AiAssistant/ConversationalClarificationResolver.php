<?php

namespace App\Services\AiAssistant;

use App\Services\AiKnowledge\KnowledgeSnapshot;

/** Resolves bounded conversational ambiguity from verified Quran text and stable catalog rules. */
final class ConversationalClarificationResolver
{
    public function __construct(
        private readonly QuranReferenceResolver $references,
        private readonly KnowledgeSnapshot $snapshot,
    ) {}

    public function handle(string $question, string $locale, array $priorState = []): ?array
    {
        if (($priorState['clarification']['kind'] ?? null) === 'rule_position') {
            $selection = $this->selectCandidate($question, $priorState['clarification']['candidates'] ?? []);
            if ($selection !== null) {
                return $this->answerCandidate($selection, $locale, $priorState);
            }
        }

        if (is_array($priorState['selected_rule_candidate'] ?? null)) {
            $candidate = $priorState['selected_rule_candidate'];
            if ($this->asksDuration($question)) {
                return $this->unavailableDuration($candidate, $locale, $priorState);
            }
            if ($this->asksStopping($question) && ($candidate['scope'] ?? null) === 'across-words') {
                return $this->stoppingAnswer($candidate, $locale, $priorState);
            }
            if ($this->asksPerformance($question)) {
                return $this->answerCandidate($candidate, $locale, $priorState);
            }
        }

        if ($this->asksAllRules($question)) {
            return null;
        }

        $phrase = $this->extractPhrase($question);
        if ($phrase === null || ! $this->asksForSpecificRuling($question)) {
            return null;
        }

        $reference = $this->references->matchVerseText($phrase);
        if (! in_array($reference['status'] ?? null, ['resolved', 'ambiguous'], true)) {
            return null;
        }
        $matches = $reference['matches'] ?? [];
        if ($matches === []) {
            return null;
        }

        $candidateSets = [];
        foreach ($matches as $match) {
            $verifiedText = $match['exact_text'] ?? null;
            if (! is_string($verifiedText)) {
                continue;
            }
            $candidateSet = $this->candidatesFromVerifiedPhrase($verifiedText);
            $signature = implode('|', array_map(
                static fn (array $candidate): string => implode(':', [
                    $candidate['kind'] ?? '',
                    $candidate['rule_id'] ?? '',
                    $candidate['following_letter'] ?? '',
                    $candidate['word'] ?? '',
                    $candidate['next_word'] ?? '',
                ]),
                $candidateSet,
            ));
            $candidateSets[$signature] = $candidateSet;
            if (count($candidateSets) > 1) {
                return null;
            }
        }
        $candidates = $candidateSets === [] ? [] : reset($candidateSets);
        if (count($candidates) <= 1) {
            return $candidates === [] ? null : $this->answerCandidate($candidates[0], $locale, $priorState);
        }

        $options = array_map(static fn (array $candidate): string => $candidate['option_label'], $candidates);
        $questionText = $locale === 'en'
            ? 'Which position do you mean? '.implode(' / ', $options).'.'
            : 'أي موضع تقصد؟ '.implode('، ', $options).'؟';
        $state = [
            'clarification' => [
                'kind' => 'rule_position',
                'phrase' => $phrase,
                'verified_phrase' => $matches[0]['exact_text'] ?? $phrase,
                'candidates' => $candidates,
                'locale' => $locale,
            ],
            'last_question' => $question,
        ];

        return $this->response('clarification_needed', $locale, $questionText, [], [], [], $state, false);
    }

    private function candidatesFromVerifiedPhrase(string $phrase): array
    {
        $words = preg_split('/\s+/u', trim($phrase), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $candidates = [];
        $catalogRules = $this->stableRules();

        foreach ($words as $index => $word) {
            $previousWord = $words[$index - 1] ?? '';
            $initialAssimilatedMeem = $index > 0 && str_starts_with($word, 'مّ')
                && (preg_match('/[\x{064B}-\x{064D}]/u', $previousWord) === 1 || $this->lastArabicLetter($previousWord) === 'ن');
            $meemShaddahCount = preg_match_all('/مّ/u', $word);
            if ((! $initialAssimilatedMeem || $meemShaddahCount > 1) && $meemShaddahCount > 0 && isset($catalogRules['meem-mushaddadah.1'])) {
                $candidates[] = $this->candidate(
                    'meem_mushaddadah', $catalogRules['meem-mushaddadah.1'], $word,
                    'الميم المشددة في «'.$word.'»', 'the doubled meem in “'.$word.'”', 'within-word',
                );
            }

            $next = $words[$index + 1] ?? null;
            if (! is_string($next)) {
                continue;
            }
            $first = $this->firstArabicLetter($next);
            if ($first === null) {
                continue;
            }

            $tanween = preg_match('/[\x{064B}-\x{064D}]/u', $word) === 1;
            if ($tanween) {
                $rule = $this->ruleForFollowingLetter('tanween', $word, $first, $catalogRules);
                if ($rule !== null) {
                    $name = $this->letterName($first, 'ar');
                    $englishName = $this->letterName($first, 'en');
                    $candidates[] = $this->candidate(
                        'tanween_before_letter', $rule, $word,
                        'التنوين في «'.$word.'» قبل حرف '.$name.' في «'.$next.'»',
                        'the tanween in “'.$word.'” before '.$englishName.' in “'.$next.'”',
                        'across-words', $first, $next,
                    );
                }
            }

            // The pinned Uthmani source can omit the final sukun mark on a
            // lexical nun-sakinah at a word boundary (e.g. «مِمَّنْ»).
            // Keep resolution bounded to exact Quran matches and stable catalog rules.
            if ($this->lastArabicLetter($word) === 'ن') {
                $rule = $this->ruleForFollowingLetter('noon', $word, $first, $catalogRules);
                if ($rule !== null) {
                    $name = $this->letterName($first, 'ar');
                    $englishName = $this->letterName($first, 'en');
                    $candidates[] = $this->candidate(
                        'noon_before_letter', $rule, $word,
                        'النون الساكنة في «'.$word.'» قبل حرف '.$name.' في «'.$next.'»',
                        'the nūn sākinah in “'.$word.'” before '.$englishName.' in “'.$next.'”',
                        'across-words', $first, $next,
                    );
                }
            }

            if ($this->lastArabicLetter($word) === 'م' && preg_match('/مْ/u', $word) === 1) {
                $rule = $this->ruleForFollowingLetter('meem', $word, $first, $catalogRules);
                if ($rule !== null) {
                    $name = $this->letterName($first, 'ar');
                    $englishName = $this->letterName($first, 'en');
                    $candidates[] = $this->candidate(
                        'meem_before_letter', $rule, $word,
                        'الميم الساكنة في «'.$word.'» قبل حرف '.$name.' في «'.$next.'»',
                        'the sākin meem in “'.$word.'” before '.$englishName.' in “'.$next.'”',
                        'across-words', $first, $next,
                    );
                }
            }
        }

        return $candidates;
    }

    private function candidate(string $kind, array $rule, string $word, string $arabic, string $english, string $scope, ?string $followingLetter = null, ?string $nextWord = null): array
    {
        return [
            'kind' => $kind,
            'rule_id' => $rule['id'],
            'hukum_id' => $rule['hukum'],
            'scope' => $scope,
            'word' => $word,
            'following_letter' => $followingLetter,
            'next_word' => $nextWord,
            'option_label' => $arabic,
            'option_label_en' => $english,
        ];
    }

    private function ruleForFollowingLetter(string $sourceType, string $word, string $letter, array $rules): ?array
    {
        $ids = match ($sourceType) {
            'noon' => [
                'ikhfa-haqiqi-noon.1', 'izhar-halqi-noon.1', 'iqlab-noon.1',
                'idgham-bi-ghunnah-noon.1', 'idgham-bila-ghunnah-noon.1',
            ],
            'tanween' => [$this->tanweenRuleId($word, 'ikhfa-haqiqi-tanween'),
                $this->tanweenRuleId($word, 'izhar-halqi-tanween'), $this->tanweenRuleId($word, 'iqlab-tanween'),
                $this->tanweenRuleId($word, 'idgham-bi-ghunnah-tanween'), $this->tanweenRuleId($word, 'idgham-bila-ghunnah-tanween')],
            'meem' => ['ikhfa-shafawi-meem.1', 'idgham-shafawi-meem.1', 'izhar-shafawi-meem.1'],
            default => [],
        };

        foreach ($ids as $id) {
            if (is_string($id) && isset($rules[$id]) && in_array($letter, $this->followingLetters($rules[$id]), true)) {
                return $rules[$id];
            }
        }

        return null;
    }

    private function tanweenRuleId(string $word, string $family): string
    {
        $variant = str_contains($word, 'ً') ? '1' : (str_contains($word, 'ٌ') ? '2' : '3');

        return $family.'.'.$variant;
    }

    private function letterName(string $letter, string $locale): string
    {
        $names = [
            'ء' => ['ar' => 'الهمزة', 'en' => 'hamzah'], 'ا' => ['ar' => 'الألف', 'en' => 'alif'],
            'ب' => ['ar' => 'الباء', 'en' => 'bā’'], 'ت' => ['ar' => 'التاء', 'en' => 'tā’'],
            'ث' => ['ar' => 'الثاء', 'en' => 'thā’'], 'ج' => ['ar' => 'الجيم', 'en' => 'jeem'],
            'ح' => ['ar' => 'الحاء', 'en' => 'ḥā’'], 'خ' => ['ar' => 'الخاء', 'en' => 'khā’'],
            'د' => ['ar' => 'الدال', 'en' => 'dāl'], 'ذ' => ['ar' => 'الذال', 'en' => 'dhāl'],
            'ر' => ['ar' => 'الراء', 'en' => 'rā’'], 'ز' => ['ar' => 'الزاي', 'en' => 'zāy'],
            'س' => ['ar' => 'السين', 'en' => 'sīn'], 'ش' => ['ar' => 'الشين', 'en' => 'shīn'],
            'ص' => ['ar' => 'الصاد', 'en' => 'ṣād'], 'ض' => ['ar' => 'الضاد', 'en' => 'ḍād'],
            'ط' => ['ar' => 'الطاء', 'en' => 'ṭā’'], 'ظ' => ['ar' => 'الظاء', 'en' => 'ẓā’'],
            'ع' => ['ar' => 'العين', 'en' => 'ʿayn'], 'غ' => ['ar' => 'الغين', 'en' => 'ghayn'],
            'ف' => ['ar' => 'الفاء', 'en' => 'fā’'], 'ق' => ['ar' => 'القاف', 'en' => 'qāf'],
            'ك' => ['ar' => 'الكاف', 'en' => 'kāf'], 'ل' => ['ar' => 'اللام', 'en' => 'lām'],
            'م' => ['ar' => 'الميم', 'en' => 'meem'], 'ن' => ['ar' => 'النون', 'en' => 'nūn'],
            'ه' => ['ar' => 'الهاء', 'en' => 'hā’'], 'و' => ['ar' => 'الواو', 'en' => 'wāw'],
            'ي' => ['ar' => 'الياء', 'en' => 'yā’'],
        ];

        return $names[$letter][$locale] ?? ($locale === 'en' ? 'the following letter' : 'الحرف التالي');
    }

    private function selectCandidate(string $question, array $candidates): ?array
    {
        $text = mb_strtolower(preg_replace('/[؟?!.,؛\s]+$/u', '', trim($question)) ?? trim($question), 'UTF-8');
        if (preg_match('/^(?:(?:قصدي|أقصد)\s*)?(?:الخيار\s*)?(?:الأولى|الاولى|اول واحد|first|the first)(?:\s|$)/u', $text) === 1) {
            return $candidates[0] ?? null;
        }
        if (preg_match('/^(?:(?:قصدي|أقصد)\s*)?(?:الحكم\s*|الخيار\s*)?(?:الثانية|الثاني|second|the second)(?:\s|$)/u', $text) === 1) {
            return $candidates[1] ?? null;
        }
        if (preg_match('/^(?:(?:قصدي|أقصد)\s*)?(?:الخيار\s*)?(?:الثالثة|الثالث|third|the third)(?:\s|$)/u', $text) === 1) {
            return $candidates[2] ?? null;
        }

        $wantsNoon = preg_match('/(?:النون|نون|nūn|noon|nun)/iu', $text) === 1;
        $wantsTanween = preg_match('/(?:التنوين|تنوين|tanween)/iu', $text) === 1;
        $wantsMeem = preg_match('/(?:الميم|ميم|meem)/iu', $text) === 1;
        if ($wantsNoon && $wantsMeem && ! $wantsTanween) {
            foreach ($candidates as $candidate) {
                if (($candidate['kind'] ?? null) === 'noon_before_letter') {
                    return $candidate;
                }
            }
        }
        if ($wantsTanween) {
            foreach ($candidates as $candidate) {
                if (($candidate['kind'] ?? null) === 'tanween_before_letter') {
                    return $candidate;
                }
            }
        }
        if ($wantsMeem) {
            $matches = array_values(array_filter($candidates, static fn (array $candidate): bool => ($candidate['kind'] ?? null) === 'meem_mushaddadah'));

            return count($matches) === 1 ? $matches[0] : null;
        }

        return null;
    }

    private function answerCandidate(array $candidate, string $locale, array $priorState): array
    {
        $rule = $this->stableRules()[$candidate['rule_id'] ?? ''] ?? null;
        if (! is_array($rule)) {
            return $this->response('knowledge_unavailable', $locale, $this->text($locale,
                'لا أستطيع التحقق من هذه القاعدة في المعرفة المحلية المعتمدة.',
                'I cannot verify this rule in the approved local knowledge.'), [], [], ['stable_catalog_rule_unavailable'], $priorState, false);
        }
        $name = $this->ruleName($candidate['hukum_id'], $locale);
        $letter = match ($candidate['kind']) {
            'noon_before_letter' => $this->text($locale, 'الميم', 'meem'),
            'tanween_before_letter' => $this->text($locale, 'الميم', 'meem'),
            default => null,
        };
        $reason = match ($candidate['kind']) {
            'noon_before_letter' => $this->text($locale,
                'لأن النون الساكنة جاء بعدها حرف '.$this->letterName((string) ($candidate['following_letter'] ?? ''), 'ar').'، وهو من حروف '.$name.'.',
                'because nūn sākinah is followed by '.$this->letterName((string) ($candidate['following_letter'] ?? ''), 'en').', which the approved catalog lists for '.$name.'.'),
            'tanween_before_letter' => $this->text($locale,
                'لأن التنوين جاء بعده حرف '.$this->letterName((string) ($candidate['following_letter'] ?? ''), 'ar').'، وهو من حروف '.$name.'.',
                'because tanween is followed by '.$this->letterName((string) ($candidate['following_letter'] ?? ''), 'en').', which the approved catalog lists for '.$name.'.'),
            'meem_before_letter' => $this->text($locale,
                'لأن الميم الساكنة جاء بعدها حرف '.$this->letterName((string) ($candidate['following_letter'] ?? ''), 'ar').'، وهذا يوافق شرط '.$name.'.',
                'because a sākin meem is followed by '.$this->letterName((string) ($candidate['following_letter'] ?? ''), 'en').', matching the approved catalog condition for '.$name.'.'),
            'meem_mushaddadah' => $this->text($locale, 'لأن الميم عليها شدة.', 'because the meem carries a shaddah.'),
            default => '',
        };
        $position = $locale === 'en' ? $candidate['option_label_en'] : $candidate['option_label'];
        $answer = $name.' — '.$position.'؛ '.$reason;
        if ($locale === 'en') {
            $answer = $name.' — '.$position.'. '.$reason;
        }
        $state = $priorState;
        $state['selected_rule_candidate'] = $candidate;
        $state['clarification']['selected_rule_candidate'] = $candidate;

        return $this->response('answered', $locale, $answer, ['catalog:'.$rule['id']], [[
            'type' => 'rule_catalog', 'evidence_id' => 'catalog:'.$rule['id'], 'rule_id' => $rule['id'],
            'rule_name' => $name, 'condition' => $rule['label']['ar'] ?? $rule['case'], 'status' => 'stable',
        ]], [], $state, true);
    }

    private function unavailableDuration(array $candidate, string $locale, array $state): array
    {
        $rule = $this->stableRules()[$candidate['rule_id'] ?? ''] ?? [];
        $name = $this->ruleName($candidate['hukum_id'] ?? '', $locale);
        $answer = $this->text($locale,
            'المصدر المحلي المعتمد يثبت '.$name.'، لكنه لا يحدد مقدار الغنة بالحركات؛ لذلك لن أخمّن مقداراً.',
            'The approved local catalog supports '.$name.', but it does not specify a ghunnah duration in harakat, so I will not guess one.');

        return $this->response('knowledge_unavailable', $locale, $answer,
            isset($rule['id']) ? ['catalog:'.$rule['id']] : [], [], ['duration_not_specified_in_approved_catalog'], $state, false);
    }

    private function stoppingAnswer(array $candidate, string $locale, array $state): array
    {
        $letter = $this->letterName((string) ($candidate['following_letter'] ?? ''), $locale);
        $answer = $this->text($locale,
            'هذا الحكم يطبّق بين كلمتين عند الوصل. إذا وقفت على «'.$candidate['word'].'» فلا يُوصَل آخرها بحرف '.$letter.' في الكلمة التالية.',
            'This rule applies across two words when they are connected. If you stop at “'.$candidate['word'].'”, its ending is not joined to '.$letter.' in the next word.');
        $rule = $this->stableRules()[$candidate['rule_id'] ?? ''] ?? [];

        return $this->response('answered', $locale, $answer, isset($rule['id']) ? ['catalog:'.$rule['id']] : [], [], [], $state, true);
    }

    private function stableRules(): array
    {
        $data = $this->snapshot->retrievalData();
        $rules = [];
        foreach (($data['rules'] ?? []) as $key => $rule) {
            if (is_array($rule) && ($rule['status'] ?? null) === 'stable') {
                $rules[$rule['id'] ?? $key] = $rule;
            }
        }

        return $rules;
    }

    private function ruleName(string $hukumId, string $locale): string
    {
        $data = $this->snapshot->retrievalData();
        foreach (($data['catalog']['hukums'] ?? []) as $hukum) {
            if (($hukum['id'] ?? null) === $hukumId) {
                if ($locale === 'ar' && is_string($hukum['label']['ar'] ?? null)) {
                    return $hukum['label']['ar'];
                }
                if ($locale === 'en' && is_string($hukum['label']['en'] ?? null)) {
                    return $hukum['label']['en'];
                }
            }
        }

        return $locale === 'ar' ? 'حكم تجويدي موثق' : 'a verified Tajweed rule';
    }

    private function followingLetters(array $rule): array
    {
        if (! is_string($rule['case'] ?? null) || preg_match('/\+\s*(?:\[([^\]]+)\]|([^+]+))$/u', $rule['case'], $match) !== 1) {
            return [];
        }
        preg_match_all('/[\p{Arabic}]/u', $match[1] !== '' ? $match[1] : ($match[2] ?? ''), $letters);

        return array_values(array_unique($letters[0] ?? []));
    }

    private function firstArabicLetter(string $word): ?string
    {
        return preg_match('/[\p{L}]/u', $word, $match) === 1 ? $match[0] : null;
    }

    private function lastArabicLetter(string $word): ?string
    {
        preg_match_all('/[\p{L}]/u', $word, $matches);

        return ($matches[0] ?? []) === [] ? null : $matches[0][count($matches[0]) - 1];
    }

    private function extractPhrase(string $question): ?string
    {
        $text = preg_replace('/^[\s؟?!.,؛"\'«»“”]+|[\s؟?!.,؛"\'«»“”]+$/u', '', trim($question)) ?? trim($question);
        if (preg_match('/[«“\"](.+?)[»”\"]/u', $text, $match) === 1) {
            return trim($match[1]);
        }
        $pattern = '/\s+(?:شو الحكم|شو حكم|ما الحكم|ما حكم|ما هو|شو|ايش|ما|حكم|the rule|what is|which rule|what tajweed)(?=\s|$|[؟?!])/iu';
        $parts = preg_split($pattern, $text, 2);
        if (is_array($parts) && count($parts) > 1) {
            $phrase = trim($parts[0]);

            return mb_strlen($phrase, 'UTF-8') >= 3 ? $phrase : null;
        }

        return null;
    }

    private function asksForSpecificRuling(string $question): bool
    {
        return preg_match('/(?:حكم|التجويد|تجويدي|tajweed|ruling|rule)/iu', $question) === 1;
    }

    private function asksAllRules(string $question): bool
    {
        return preg_match('/(?:جميع|كل|كلّ|ما الأحكام|ما هي الأحكام|الأحكام الموجودة|all rules|every rule)/iu', $question) === 1;
    }

    private function asksDuration(string $question): bool
    {
        return preg_match('/(?:كم\s*(?:حركة|حركات)|مقدار\s*(?:الغنة|المد)|how many harakat|duration)/iu', $question) === 1;
    }

    private function asksStopping(string $question): bool
    {
        return preg_match('/(?:إذا\s*وقفت|لو\s*وقفت|بالوقف|عند الوقف|if i stop|when stopping)/iu', $question) === 1;
    }

    private function asksPerformance(string $question): bool
    {
        return preg_match('/(?:كيف.*(?:أؤديه|أدائه|أؤديها|أداؤه)|طريقة.*(?:الأداء|أدائه)|شو الطريقة.*(?:أدائه|أداؤه)|how to perform|how should i perform|how do i pronounce)/iu', $question) === 1;
    }

    private function response(string $status, string $locale, string $answer, array $ids, array $claims, array $limitations, array $state, bool $charge): array
    {
        return [
            'body' => ['schema_version' => 'assistant-response-v1', 'status' => $status, 'locale' => $locale,
                'answer' => $answer, 'evidence_ids' => $ids, 'claims' => $claims, 'limitations' => $limitations],
            'evidence' => ['schema_version' => 'evidence-package-v1', 'snapshot_identity' => $this->snapshot->retrievalData()['identity'] ?? null,
                'items' => $claims, 'limitations' => $limitations],
            'charge' => $charge,
            'context_state' => $state,
        ];
    }

    private function text(string $locale, string $ar, string $en): string
    {
        return $locale === 'en' ? $en : $ar;
    }
}
