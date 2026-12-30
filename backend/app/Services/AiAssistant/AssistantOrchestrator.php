<?php

namespace App\Services\AiAssistant;

use App\Services\AiAssistant\Contracts\LanguageModelProvider;
use App\Services\AiKnowledge\DeterministicContextResolver;
use App\Services\AiKnowledge\DeterministicRetrievalService;
use App\Services\AiKnowledge\DeterministicTajweedRuleEngine;
use App\Services\AiKnowledge\KnowledgeSnapshot;

final class AssistantOrchestrator
{
    public function __construct(
        private readonly IntentResolver $intents,
        private readonly QuranReferenceResolver $references,
        private readonly DeterministicRetrievalService $retrieval,
        private readonly DeterministicContextResolver $contexts,
        private readonly EvidenceAssembler $evidence,
        private readonly AssistantResponseValidator $validator,
        private readonly PlatformFactRepository $platformFacts,
        private readonly KnowledgeSnapshot $snapshot,
        private readonly LanguageModelProvider $languageModel,
        private readonly ModelDraftValidator $draftValidator,
        private readonly TajweedRuleCatalogService $ruleCatalog,
        private readonly ConversationalClarificationResolver $clarifications,
        private readonly DeterministicTajweedRuleEngine $ruleEngine,
    ) {}

    public function answer(string $question, string $locale, string $role, array $context = [], array $priorState = []): array
    {
        $locale = $this->answerLocale($question, $locale);
        $intent = $this->intents->resolve($question, $locale, $priorState === [] ? null : $priorState);
        $modelUnderstanding = null;
        $shouldInterpretWithGroq = config('ai_assistant.provider') === 'groq'
            && config('ai_assistant.groq.enabled', false)
            && ! in_array($intent['primary'] ?? null, ['out_of_scope'], true);
        $shouldInterpret = $shouldInterpretWithGroq
            || in_array($intent['primary'] ?? null, ['ambiguous', 'unsupported'], true);
        if (config('ai_assistant.llm_enabled', false) && $shouldInterpret) {
            try {
                $classificationDraft = $this->languageModel->draft([
                    'question' => $question,
                    'locale' => $locale,
                    'intent' => $intent['primary'],
                    'conversation_context' => [
                        'prior_intent' => $priorState['intent'] ?? null,
                        'reference_text' => $priorState['reference_text'] ?? null,
                        'target_text' => $priorState['target_text'] ?? null,
                        'context_mode' => $priorState['context_mode'] ?? null,
                        'pending_clarification' => $priorState['pending_clarification'] ?? null,
                    ],
                ], ['items' => []]);
                $classificationValidation = $this->draftValidator->validate($classificationDraft, ['items' => []], $locale);
                if (($classificationValidation['valid'] ?? false) === true) {
                    $modelUnderstanding = $classificationDraft['understanding'] ?? null;
                }
                if (($classificationValidation['valid'] ?? false) === true
                    && in_array($classificationDraft['intent'], ['general_tajweed', 'verse_or_word_question', 'rule_explanation', 'quran_lookup', 'wasl_waqf', 'follow_up', 'platform_usage'], true)) {
                    $deterministicNeedsHelp = in_array($intent['primary'] ?? null, ['ambiguous', 'unsupported'], true);
                    $modelConfirmsFollowUp = $priorState !== [] && $classificationDraft['intent'] === 'follow_up';
                    if ($deterministicNeedsHelp || $modelConfirmsFollowUp) {
                        $intent['primary'] = $classificationDraft['intent'];
                    }
                }
            } catch (\Throwable) {
                // Keep the deterministic intent when the local model is unavailable.
            }
        }
        if (($intent['primary'] ?? null) === 'platform_usage' || in_array('platform_usage', $intent['parts'] ?? [], true)) {
            return $this->answerPlatform($question, $locale, $role);
        }
        $conversationalAnswer = $this->clarifications->handle($question, $locale, $priorState);
        if ($conversationalAnswer !== null) {
            return $conversationalAnswer;
        }
        if ($priorState !== [] && $this->isGeneralRuleQuestion($question, [])) {
            $catalogAnswer = $this->ruleCatalog->answer($question, $locale);
            if ($catalogAnswer !== null) {
                return $catalogAnswer;
            }
        }
        if (($intent['primary'] ?? null) === 'out_of_scope') {
            return $this->simple('out_of_scope', $locale, $this->text($locale,
                '????? ????? ?????? ????????. ??????? ????? ???????.',
                'I can help with Tajweed learning and verified platform guidance only.'), false);
        }
        if (($intent['primary'] ?? null) === 'unsupported') {
            return $this->simple('unsupported', $locale, $this->text($locale,
                '????? ??? ?????? ??? ????? ??????? ???????.',
                'Please ask a Tajweed learning or platform guidance question.'), false);
        }
        $requestContext = is_array($context['context'] ?? null) ? $context['context'] : [];
        $reference = isset($context['verse_ref']['surah_number'], $context['verse_ref']['ayah_number'])
            ? $this->references->verify((int) $context['verse_ref']['surah_number'], (int) $context['verse_ref']['ayah_number'], 'explicit_request')
            : $this->references->resolve($question, $priorState);
        $proposedReferenceText = is_array($modelUnderstanding) ? ($modelUnderstanding['reference_text'] ?? null) : null;
        if (($reference['status'] ?? null) !== 'resolved' && is_string($proposedReferenceText)
            && trim($proposedReferenceText) !== '' && str_contains($question, $proposedReferenceText)) {
            // The model only proposes a literal substring; local pinned Quran search
            // decides whether it is a valid and unambiguous reference.
            $reference = $this->references->matchVerseText($proposedReferenceText);
        }
        if (($reference['status'] ?? null) === 'ambiguous') {
            if (is_array($reference['matches'] ?? null) && $reference['matches'] !== [] && $this->isTajweedQuestion($question, $intent, $priorState)) {
                $naturalAnswer = $this->answerRepeatedPhrase($question, $locale, $reference['matches'], $context, $priorState);
                if ($naturalAnswer !== null) {
                    return $naturalAnswer;
                }
                $computedAnswer = $this->answerComputedRepeatedPhrase($question, $locale, $reference['matches'], $requestContext);
                if ($computedAnswer !== null) {
                    return $computedAnswer;
                }
            }

            return $this->simple('clarification_needed', $locale, $this->text($locale, 'وضّح رقم السورة والآية أو أرسل جزءاً أقصر من النص.', 'Please clarify the surah and ayah, or provide a shorter verse excerpt.'), false);
        }
        if (($reference['status'] ?? null) === 'invalid_reference') {
            return $this->simple('clarification_needed', $locale, $this->text($locale, 'لم أتحقق من هذا المرجع في نص القرآن المعتمد. راجع رقم السورة والآية.', 'I could not verify that reference in the pinned Quran text. Please check the surah and ayah numbers.'), false);
        }
        if (($reference['status'] ?? null) !== 'resolved') {
            if ($this->asksForAllRulings($question)) {
                return $this->simple('clarification_needed', $locale, $this->text($locale,
                    'أرسل نص الآية أو رقم السورة والآية لأحدد الأحكام الموجودة فيها.',
                    'Share the verse text or its surah and ayah so I can identify the rulings in it.'), false);
            }
            if (($reference['status'] ?? null) === 'not_found' && $this->isGeneralRuleQuestion($question, $priorState)) {
                $catalogAnswer = $this->ruleCatalog->answer($question, $locale);
                if ($catalogAnswer !== null) {
                    return $catalogAnswer;
                }
            }
            $message = $this->text($locale, 'حدّد السورة والآية أو أرسل نصاً قرآنياً قصيراً لأتحقق منه.', 'Please provide a surah and ayah reference or a short Quran excerpt for verification.');

            return $this->simple('clarification_needed', $locale, $message, false);
        }
        if (! isset($reference['verse'])) {
            $matches = $reference['matches'] ?? [];
            $reference = $this->references->verify((int) $reference['surah_number'], (int) $reference['ayah_number'], $reference['method'] ?? 'verified_quran_text');
            $reference['matches'] = $matches;
        }
        if (($reference['status'] ?? null) !== 'resolved' || ! is_array($reference['verse'] ?? null)) {
            return $this->simple('knowledge_unavailable', $locale, $this->text($locale, 'تعذّر التحقق من النص القرآني حالياً.', 'Verified Quran text is temporarily unavailable.'), false);
        }

        $verse = $reference['verse'];
        $knowledge = $this->retrieval->byVerse((int) $verse['surah_number'], (int) $verse['ayah_number']);
        $context = $this->contextFromExplicitFollowUp($question, $requestContext, $priorState);
        $context = $this->contextForReference($context, (int) $verse['surah_number'], (int) $verse['ayah_number']);
        $resolution = $this->contexts->resolveVerse((int) $verse['surah_number'], (int) $verse['ayah_number'], $context);
        $samePriorReference = (int) ($priorState['canonical_reference']['surah_number'] ?? 0) === (int) $verse['surah_number']
            && (int) ($priorState['canonical_reference']['ayah_number'] ?? 0) === (int) $verse['ayah_number'];
        $followUpState = $samePriorReference ? $priorState : [];
        if ($samePriorReference && is_string($priorState['candidate_id'] ?? null)
            && (($intent['primary'] ?? null) === 'follow_up' || in_array('follow_up', $intent['parts'] ?? [], true))) {
            $resolution['results'] = array_values(array_filter($resolution['results'] ?? [], static fn (array $result): bool => ($result['occurrence']['candidate_id'] ?? null) === $priorState['candidate_id']));
        }
        $evidence = $this->evidence->assemble($reference, $resolution);
        $wantsTajweed = $this->isTajweedQuestion($question, $intent, $followUpState);

        if (! $wantsTajweed) {
            $body = $this->response('answered', $locale, $verse['text_uthmani'], ['quran:'.$verse['surah_number'].':'.$verse['ayah_number']], [[
                'type' => 'verse_text', 'evidence_id' => 'quran:'.$verse['surah_number'].':'.$verse['ayah_number'], 'text' => $verse['text_uthmani'],
            ]], [], $evidence);

            return ['body' => $body, 'charge' => true, 'context_state' => $this->contextState($reference, null, $evidence, $locale, $context)];
        }

        if (($knowledge['reference_scope'] ?? null) === 'outside_pilot') {
            $computedResults = $this->computedResultsForQuestion($question, $verse, $requestContext, $priorState, $reference);
            if ($computedResults !== []) {
                return $this->answerComputedRuleCandidates($computedResults, $reference, $locale, $requestContext);
            }
            $body = $this->response('knowledge_unavailable', $locale,
                $this->text($locale, 'هذا النص متحقق، لكن تغطية مواضع أحكام التجويد المراجعة متاحة في السور 108–114 فقط.', 'The verse text is verified, but reviewed Tajweed occurrence coverage is available only for Surahs 108-114.'),
                ['quran:'.$verse['surah_number'].':'.$verse['ayah_number']], [[
                    'type' => 'verse_text', 'evidence_id' => 'quran:'.$verse['surah_number'].':'.$verse['ayah_number'], 'text' => $verse['text_uthmani'],
                ]], ['reviewed_tajweed_coverage_outside_pilot'], $evidence);

            return ['body' => $body, 'charge' => false, 'context_state' => $this->contextState($reference, null, $evidence, $locale, $context)];
        }

        $results = $resolution['results'] ?? [];
        $hint = $this->ruleHint($question);
        if ($hint !== null) {
            $results = array_values(array_filter($results, static fn (array $result): bool => str_contains(mb_strtolower((string) ($result['occurrence']['rule']['id'] ?? ''), 'UTF-8'), $hint)));
        }
        $matchedSpan = $reference['matches'][0] ?? null;
        if (! is_array($matchedSpan) && preg_match('/[«"“](.+?)[»"”]/u', $question, $quoted) === 1) {
            $phraseReference = $this->references->matchVerseText(trim($quoted[1]));
            foreach (($phraseReference['matches'] ?? []) as $phraseMatch) {
                if ((int) ($phraseMatch['surah_number'] ?? 0) === (int) $verse['surah_number']
                    && (int) ($phraseMatch['ayah_number'] ?? 0) === (int) $verse['ayah_number']) {
                    $matchedSpan = $phraseMatch;
                    break;
                }
            }
        }
        if (is_array($matchedSpan)) {
            $results = array_values(array_filter($results, static function (array $result) use ($matchedSpan): bool {
                $span = $result['occurrence']['span'] ?? null;

                return is_array($span) && ($span['start_code_point'] ?? PHP_INT_MAX) < ($matchedSpan['end_code_point'] ?? -1)
                    && ($span['end_code_point'] ?? -1) > ($matchedSpan['start_code_point'] ?? PHP_INT_MAX);
            }));
        }
        $results = $this->focusResultsForQuestion($question, $results);
        if (config('ai_assistant.llm_enabled', false) && config('ai_assistant.provider') !== 'groq' && $results !== []) {
            try {
                $draft = $this->languageModel->draft([
                    'question' => $question,
                    'locale' => $locale,
                    'intent' => $intent['primary'] ?? null,
                    'conversation_context' => [
                        'reference' => ['surah_number' => $verse['surah_number'], 'ayah_number' => $verse['ayah_number']],
                        'prior_context' => $followUpState,
                        'explicit_context' => $context,
                    ],
                ], $evidence);
                $validatedDraft = $this->draftValidator->validate($draft, $evidence, $locale);
                if (($validatedDraft['valid'] ?? false) === true) {
                    $proposedIds = array_values(array_unique(array_merge(...array_map(
                        static fn (array $segment): array => $segment['evidence_ids'] ?? [],
                        $draft['segments'] ?? [],
                    ))));
                    if ($proposedIds !== []) {
                        $selectedResults = array_values(array_filter($results, static fn (array $result): bool => in_array(
                            'pilot:'.($result['occurrence']['candidate_id'] ?? ''),
                            $proposedIds,
                            true,
                        )));
                        if ($selectedResults !== []) {
                            $results = $selectedResults;
                        }
                    }
                }
            } catch (\Throwable) {
                // Local-model failure is intentionally a deterministic-path fallback.
            }
        }
        if ($results === []) {
            $computedResults = $this->computedResultsForQuestion($question, $verse, $context, $followUpState, $reference);
            if ($computedResults !== []) {
                return $this->answerComputedRuleCandidates($computedResults, $reference, $locale, $context);
            }
            $body = $this->response('knowledge_unavailable', $locale,
                $this->text($locale, 'لم أجد موضعاً مؤهلاً مطابقاً في تغطية Pilot المراجعة. هذا لا يثبت غياب حكم تجويدي عن الآية.', 'No matching eligible occurrence was found in the reviewed Pilot coverage. This does not establish that the verse has no Tajweed ruling.'),
                ['quran:'.$verse['surah_number'].':'.$verse['ayah_number']], [[
                    'type' => 'verse_text', 'evidence_id' => 'quran:'.$verse['surah_number'].':'.$verse['ayah_number'], 'text' => $verse['text_uthmani'],
                ]], ['no_reviewed_occurrence_is_not_proof_of_absence'], $evidence);

            return ['body' => $body, 'charge' => false, 'context_state' => $this->contextState($reference, null, $evidence, $locale, $context)];
        }

        $settled = array_values(array_filter($results, static fn (array $result): bool => in_array($result['resolution_status'] ?? null, ['applicable', 'approved_alternative', 'not_applicable'], true)));
        if ($settled === []) {
            if ($results !== [] && count(array_unique(array_column($results, 'resolution_status'))) === 1
                && ($results[0]['resolution_status'] ?? null) === 'context_required') {
                $conditional = $this->answerConditionalResults($question, $locale, $reference, $results, $evidence, $context);
                if ($conditional !== null) {
                    return $conditional;
                }
            }
            $body = $this->response('clarification_needed', $locale,
                $this->text($locale, 'أحتاج إلى سياق الوصل أو الوقف لهذا الموضع قبل تحديد النتيجة.', 'I need the recitation context at this position before determining the result.'),
                ['quran:'.$verse['surah_number'].':'.$verse['ayah_number']], [[
                    'type' => 'verse_text', 'evidence_id' => 'quran:'.$verse['surah_number'].':'.$verse['ayah_number'], 'text' => $verse['text_uthmani'],
                ]], ['context_required_or_unresolved'], $evidence);

            return ['body' => $body, 'charge' => false, 'context_state' => $this->contextState($reference, $results[0]['occurrence']['candidate_id'] ?? null, $evidence, $locale, $context)];
        }

        $claims = [];
        $evidenceIds = [];
        $lines = [];
        foreach ($settled as $result) {
            $occurrence = $result['occurrence'];
            $id = 'pilot:'.$occurrence['candidate_id'];
            $evidenceIds[] = $id;
            $outcome = $result['selected_outcome'] ?? [];
            $ruleId = $occurrence['rule']['id'] ?? '';
            $label = $this->ruleCatalog->displayName($ruleId, $locale) ?? $this->text($locale, 'حكم تجويدي موثق', 'a reviewed Tajweed rule');
            $harakat = $outcome['harakat'] ?? null;
            $line = $label;
            if (($result['resolution_status'] ?? null) === 'not_applicable') {
                $line = $this->text($locale, 'عند الوقف، لا يجري حكم بين الكلمتين', 'When stopping, no cross-word ruling applies');
            } else {
                $reason = $this->ruleReason($ruleId, $occurrence, $locale);
                if ($reason !== null) {
                    $line .= $this->text($locale, '؛ ', '; ').$reason;
                }
            }
            if (is_array($harakat) && $harakat !== []) {
                $line .= $this->text($locale, '، المقدار المعتمد ', ', approved length ').implode(' أو ', $harakat).$this->text($locale, ' حركات.', ' harakat.');
            } else {
                $line .= '.';
            }
            $lines[] = $line;
            $claims[] = [
                'type' => 'rule_occurrence', 'evidence_id' => $id,
                'candidate_id' => $occurrence['candidate_id'], 'rule_id' => $ruleId,
                'rule_name' => $label,
                'surah_number' => $occurrence['surah_number'] ?? null,
                'ayah_number' => $occurrence['ayah_number'] ?? null,
                'word_text' => $occurrence['word_text'] ?? null,
                'target_text' => $occurrence['target_text'], 'context_status' => $result['resolution_status'],
                ...($harakat === null ? [] : ['harakat' => $harakat]),
            ];
        }
        $quranId = 'quran:'.$verse['surah_number'].':'.$verse['ayah_number'];
        array_unshift($evidenceIds, $quranId);
        array_unshift($claims, ['type' => 'verse_text', 'evidence_id' => $quranId, 'text' => $verse['text_uthmani']]);
        $body = $this->response('answered', $locale, implode("\n", $lines), $evidenceIds, $claims, $evidence['limitations'] ?? [], $evidence);

        return ['body' => $body, 'charge' => true, 'context_state' => $this->contextState($reference, count($settled) === 1 ? $settled[0]['occurrence']['candidate_id'] : null, $evidence, $locale, $context)];
    }

    private function answerComputedRepeatedPhrase(string $question, string $locale, array $matches, array $context): ?array
    {
        if (count($matches) > 100) {
            return null;
        }
        $hint = $this->ruleHint($question);
        $byReference = [];
        foreach ($matches as $match) {
            if (! is_array($match) || ! isset($match['surah_number'], $match['ayah_number'])) {
                continue;
            }
            $scan = $this->ruleEngine->applyToVerse((int) $match['surah_number'], (int) $match['ayah_number'], $context);
            $items = array_values(array_filter($scan['results'] ?? [], static function (array $item) use ($match, $hint): bool {
                $overlaps = ($item['span']['start_code_point'] ?? PHP_INT_MAX) < ($match['end_code_point'] ?? -1)
                    && ($item['span']['end_code_point'] ?? -1) > ($match['start_code_point'] ?? PHP_INT_MAX);

                return $overlaps && ($hint === null || str_contains(mb_strtolower((string) ($item['rule_id'] ?? ''), 'UTF-8'), $hint));
            }));
            $items = $this->preferUniqueCrossWordCandidate($question, $items);
            if ($items === []) {
                return null;
            }
            $signatureItems = array_values(array_unique(array_map(static fn (array $item): string => ($item['rule_id'] ?? '').':'.($item['context_status'] ?? ''), $items)));
            sort($signatureItems);
            $byReference[] = ['signature' => implode('|', $signatureItems), 'items' => $items, 'reference' => $match];
        }
        if ($byReference === [] || count(array_unique(array_column($byReference, 'signature'))) !== 1) {
            return null;
        }
        $items = [];
        foreach ($byReference as $entry) {
            foreach ($entry['items'] as $item) {
                $items[($item['rule_id'] ?? '').':'.($item['context_status'] ?? '')] ??= $item;
            }
        }

        return $this->answerComputedRuleCandidates(array_slice(array_values($items), 0, 12), $byReference[0]['reference'], $locale, $context);
    }

    private function computedResultsForQuestion(string $question, array $verse, array $context, array $priorState, array $reference): array
    {
        $scan = $this->ruleEngine->applyToVerse((int) $verse['surah_number'], (int) $verse['ayah_number'], $context);
        $results = $scan['results'] ?? [];
        if ($results === []) {
            return [];
        }

        $hint = $this->ruleHint($question);
        if ($hint !== null) {
            $results = array_values(array_filter($results, static fn (array $item): bool => str_contains(mb_strtolower((string) ($item['rule_id'] ?? ''), 'UTF-8'), $hint)));
        }
        $priorCandidate = $priorState['computed_candidate'] ?? null;
        if ($hint === null && is_array($priorCandidate) && is_string($priorCandidate['rule_id'] ?? null)) {
            $results = array_values(array_filter($results, static fn (array $item): bool => ($item['rule_id'] ?? null) === $priorCandidate['rule_id']));
        }
        $matchedSpan = $reference['matches'][0] ?? null;
        if (is_array($matchedSpan)) {
            $results = array_values(array_filter($results, static function (array $item) use ($matchedSpan): bool {
                return ($item['span']['start_code_point'] ?? PHP_INT_MAX) < ($matchedSpan['end_code_point'] ?? -1)
                    && ($item['span']['end_code_point'] ?? -1) > ($matchedSpan['start_code_point'] ?? PHP_INT_MAX);
            }));
        }

        $results = $this->preferUniqueCrossWordCandidate($question, $results);

        return array_slice($results, 0, 12);
    }

    private function preferUniqueCrossWordCandidate(string $question, array $results): array
    {
        if ($results === [] || $this->asksForAllRulings($question)) {
            return $results;
        }

        $crossWordRules = array_values(array_filter($results, static function (array $item): bool {
            $target = $item['target_text'] ?? null;

            return is_string($target) && preg_match('/\s/u', trim($target)) === 1;
        }));

        return count($crossWordRules) === 1 ? $crossWordRules : $results;
    }

    private function answerComputedRuleCandidates(array $results, array $reference, string $locale, array $context): array
    {
        $data = $this->snapshot->retrievalData() ?? [];
        $items = [];
        $claims = [];
        $lines = [];
        foreach ($results as $result) {
            $rule = $data['rules'][$result['rule_id'] ?? ''] ?? null;
            if (! is_array($rule)) {
                continue;
            }
            $name = $this->ruleCatalog->displayName($rule['id'], $locale)
                ?? ($rule['label'][$locale] ?? ($locale === 'ar' ? 'حكم تجويدي' : 'a Tajweed rule'));
            $item = array_merge($result, [
                'kind' => 'computed_rule_candidate',
                'condition' => str_starts_with((string) $rule['id'], 'iqlab-noon')
                    ? $this->text($locale, 'النون الساكنة يتبعها حرف الباء', 'a noon sakinah is followed by the letter ba')
                    : ($rule['label'][$locale] ?? $rule['label']['ar'] ?? $rule['case']),
                'status' => 'computed_candidate',
                'review_status' => 'not_manually_reviewed',
            ]);
            $items[] = $item;
            $displayTarget = $this->displayTargetText($item, $reference);
            $claims[] = [
                'type' => 'computed_rule_candidate',
                'evidence_id' => $item['evidence_id'],
                'candidate_id' => $item['candidate_id'],
                'rule_id' => $item['rule_id'],
                'surah_number' => $item['surah_number'],
                'ayah_number' => $item['ayah_number'],
                'target_text' => $item['target_text'],
                'span' => $item['span'],
                'context_status' => $item['context_status'],
            ];
            $sameSpanWithoutGhunnah = str_starts_with((string) $item['rule_id'], 'idgham-kamil-tanween')
                && count(array_filter($results, static fn (array $candidate): bool => str_starts_with((string) ($candidate['rule_id'] ?? ''), 'idgham-bila-ghunnah-tanween')
                    && ($candidate['span']['start_code_point'] ?? null) === ($item['span']['start_code_point'] ?? null)
                    && ($candidate['span']['end_code_point'] ?? null) === ($item['span']['end_code_point'] ?? null))) > 0;
            if ($sameSpanWithoutGhunnah) {
                // The catalog records two compatible facets for this exact tanween-to-lam/ra span.
                // Retain both evidence claims, but render one concise teaching line.
                continue;
            }
            $line = $locale === 'ar'
                ? 'في «'.$displayTarget.'»: '.$name
                : 'At "'.$displayTarget.'": '.$name;
            if ($item['context_status'] === 'context_required') {
                if (str_starts_with((string) $item['rule_id'], 'madd-tabee-kalimi')) {
                    $line .= $locale === 'ar'
                        ? ' يتحدد الوصف بالوصل والوقف: عند الوصل مع الهمزة في الكلمة التالية يكون مدّاً منفصلاً، وعند الوقف على الأولى لا يقع سبب المد المنفصل.'
                        : ' its classification depends on connection: connecting to the next-word hamzah makes it separate madd; stopping on the first word removes that cross-word cause.';
                } else {
                    $line .= $locale === 'ar'
                        ? ' عند الوصل؛ وعند الوقف على الكلمة الأولى لا يجري الحكم بين الكلمتين.'
                        : ' when connected; stopping at the first word prevents a cross-word ruling.';
                }
            } else {
                $condition = $locale === 'ar' ? ($item['condition'] ?? null) : ($rule['case'] ?? null);
                if (is_string($condition) && $condition !== '') {
                    $line .= $locale === 'ar' ? ' لأن شرط القاعدة هو: '.$condition.'.' : ' The matched catalog condition is: '.$condition.'.';
                }
            }
            $line .= $locale === 'ar'
                ? ' هذا اكتشاف آلي ولم يُراجع يدوياً ضمن Pilot.'
                : ' This is an automatic detection and has not been manually reviewed in the Pilot.';
            $lines[] = $line;
        }
        if ($items === []) {
            return $this->simple('knowledge_unavailable', $locale, $this->text($locale,
                'لم أتمكن من التحقق من نتيجة آلية لهذه القاعدة.',
                'I could not verify an automatic result for this rule.'), false);
        }

        $evidence = [
            'schema_version' => 'evidence-package-v1',
            'snapshot_identity' => $data['identity'] ?? null,
            'items' => $items,
            'limitations' => ['computed_candidates_are_not_manually_reviewed'],
        ];
        $answer = implode("\n", $lines);
        $body = $this->response('answered', $locale, $answer, array_column($items, 'evidence_id'), $claims,
            ['computed_candidate_not_manually_reviewed'], $evidence);
        $state = [
            'locale' => $locale,
            'canonical_reference' => ['surah_number' => $reference['surah_number'] ?? null, 'ayah_number' => $reference['ayah_number'] ?? null],
            'computed_candidates' => $items,
            'computed_candidate' => count($items) === 1 ? $items[0] : null,
            'explicit_context' => $context,
        ];

        return ['body' => $body, 'charge' => true, 'context_state' => $state, 'evidence' => $evidence];
    }

    /** Expand a computed cross-word span for display using exact verified verse text. */
    private function displayTargetText(array $item, array $reference): string
    {
        $target = is_string($item['target_text'] ?? null) ? $item['target_text'] : '';
        $verse = $this->snapshot->findVerse((int) ($reference['surah_number'] ?? 0), (int) ($reference['ayah_number'] ?? 0));
        $span = $item['span'] ?? null;
        if (! is_array($verse) || ! is_array($span)
            || ! isset($span['start_code_point'], $span['end_code_point'])
            || preg_match_all('/\\S+/u', $verse['text_uthmani'], $words, PREG_OFFSET_CAPTURE) < 2) {
            return $target;
        }

        $start = (int) $span['start_code_point'];
        $end = (int) $span['end_code_point'];
        $matchedWords = [];
        foreach ($words[0] as [$word, $byteOffset]) {
            $wordStart = mb_strlen(substr($verse['text_uthmani'], 0, $byteOffset), 'UTF-8');
            $wordEnd = $wordStart + mb_strlen($word, 'UTF-8');
            if ($wordStart < $end && $wordEnd > $start) {
                $matchedWords[] = [$wordStart, $wordEnd];
            }
        }
        if (count($matchedWords) < 2) {
            return $target;
        }

        $first = $matchedWords[0][0];
        $last = $matchedWords[array_key_last($matchedWords)][1];

        return mb_substr($verse['text_uthmani'], $first, $last - $first, 'UTF-8');
    }

    private function answerRepeatedPhrase(string $question, string $locale, array $matches, array $context, array $priorState): ?array
    {
        if (count($matches) > 100) {
            return null;
        }
        $results = [];
        foreach ($matches as $match) {
            if (! is_array($match) || ! isset($match['surah_number'], $match['ayah_number'])) {
                continue;
            }
            $reference = $this->references->verify((int) $match['surah_number'], (int) $match['ayah_number'], 'verified_quran_text');
            if (($reference['status'] ?? null) !== 'resolved') {
                continue;
            }
            $resolution = $this->contexts->resolveVerse((int) $match['surah_number'], (int) $match['ayah_number'], []);
            foreach (($resolution['results'] ?? []) as $result) {
                $span = $result['occurrence']['span'] ?? null;
                if (! is_array($span) || (int) ($span['start_code_point'] ?? PHP_INT_MAX) >= (int) ($match['end_code_point'] ?? -1)
                    || (int) ($span['end_code_point'] ?? -1) <= (int) ($match['start_code_point'] ?? PHP_INT_MAX)) {
                    continue;
                }
                $result['reference'] = $reference;
                $results[] = $result;
            }
        }
        $results = $this->focusResultsForQuestion($question, $results);
        if ($results === []) {
            return null;
        }
        $ruleIds = array_values(array_unique(array_map(static fn (array $result): string => (string) ($result['occurrence']['rule']['id'] ?? ''), $results)));
        if (count($ruleIds) !== 1 || $ruleIds[0] === '') {
            return null;
        }
        $statuses = array_values(array_unique(array_column($results, 'resolution_status')));
        if ($statuses === ['context_required']) {
            return $this->answerConditionalResults($question, $locale, $results[0]['reference'], $results, [], $context);
        }
        if (count($statuses) !== 1 || ! in_array($statuses[0], ['applicable', 'approved_alternative', 'not_applicable'], true)) {
            return null;
        }

        $items = [];
        $claims = [];
        $ids = [];
        foreach ($results as $result) {
            $reference = $result['reference'];
            $package = $this->evidence->assemble($reference, ['results' => [$result], 'reference_scope' => 'in_pilot']);
            foreach ($package['items'] as $item) {
                if (($item['kind'] ?? null) === 'reviewed_pilot_occurrence') {
                    $items[] = $item;
                    $ids[] = $item['evidence_id'];
                    $claims[] = [
                        'type' => 'rule_occurrence', 'evidence_id' => $item['evidence_id'],
                        'candidate_id' => $item['candidate_id'], 'rule_id' => $item['rule_id'],
                        'rule_name' => $item['rule_name'], 'target_text' => $item['target_text'],
                        'surah_number' => $item['surah_number'], 'ayah_number' => $item['ayah_number'],
                        'word_text' => $item['word_text'],
                        'context_status' => $item['context_status'],
                        ...(! empty($item['selected_outcome']['harakat']) ? ['harakat' => $item['selected_outcome']['harakat']] : []),
                    ];
                }
            }
        }
        $name = $this->ruleCatalog->displayName($ruleIds[0], $locale) ?? $this->text($locale, 'حكم تجويدي موثق', 'a reviewed Tajweed rule');
        $reason = $this->ruleReason($ruleIds[0], $results[0]['occurrence'], $locale);
        $answer = $this->text($locale, 'عند الوصل: ', 'When connecting: ').$name.($reason === null ? '' : $this->text($locale, '؛ '.$reason, '; '.$reason))
            .$this->text($locale, '. وعند الوقف على «'.$word.'»: لا يجري حكم بين الكلمتين.', '. When stopping on "'.$word.'", no cross-word ruling applies.');
        $body = $this->response('answered', $locale, $answer, $ids, $claims, [], $evidence);

        return ['body' => $body, 'charge' => true, 'context_state' => $this->contextState($results[0]['reference'], $results[0]['occurrence']['candidate_id'], $evidence, $locale, [])];
    }

    private function answerConditionalResults(string $question, string $locale, array $reference, array $results, array $evidence, array $context): ?array
    {
        if ($results === []) {
            return null;
        }
        $first = $results[0];
        $occurrence = $first['occurrence'] ?? [];
        $ruleId = $occurrence['rule']['id'] ?? null;
        $outcomes = $first['conditional_outcomes'] ?? [];
        if (! is_string($ruleId) || ! is_array($outcomes)
            || count(array_unique(array_map(static fn (array $result): string => (string) ($result['occurrence']['rule']['id'] ?? ''), $results))) !== 1
            || count(array_unique(array_map(static fn (array $result): string => hash('sha256', json_encode($result['conditional_outcomes'] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), $results))) !== 1) {
            return null;
        }
        $wasl = null;
        $waqf = null;
        foreach ($outcomes as $outcome) {
            if (! is_array($outcome) || ($outcome['approval_status'] ?? null) !== 'owner_approved') {
                continue;
            }
            if (($outcome['context'] ?? null) === 'wasl_across_recorded_word_boundary' && ($outcome['result'] ?? null) === 'original_catalog_rule') {
                $wasl = $outcome;
            }
            if (($outcome['context'] ?? null) === 'waqf_on_left_word' && ($outcome['result'] ?? null) === 'no_cross_word_occurrence') {
                $waqf = $outcome;
            }
        }
        if ($wasl === null || $waqf === null) {
            return null;
        }

        $items = [];
        $claims = [];
        $ids = [];
        foreach ($results as $result) {
            $package = $this->evidence->assemble($result['reference'] ?? $reference, ['results' => [$result], 'reference_scope' => 'in_pilot']);
            foreach ($package['items'] as $item) {
                if (($item['kind'] ?? null) !== 'reviewed_pilot_occurrence') {
                    continue;
                }
                $items[] = $item;
                $ids[] = $item['evidence_id'];
                $claims[] = [
                    'type' => 'conditional_rule', 'evidence_id' => $item['evidence_id'],
                    'candidate_id' => $item['candidate_id'], 'rule_id' => $item['rule_id'],
                    'rule_name' => $locale === 'ar' ? $item['rule_name'] : $item['rule_name_en'],
                    'word_text' => $item['word_text'], 'surah_number' => $item['surah_number'],
                    'ayah_number' => $item['ayah_number'], 'conditional_outcomes' => $item['conditional_outcomes'],
                ];
            }
        }
        if ($items === []) {
            return null;
        }
        $name = $this->ruleCatalog->displayName($ruleId, $locale) ?? $this->text($locale, 'حكم تجويدي موثق', 'a reviewed Tajweed rule');
        $word = $occurrence['word_text'] ?? '';
        $reason = $this->ruleReason($ruleId, $occurrence, $locale);
        $answer = $this->text($locale, 'عند الوصل: ', 'When connecting: ').$name.($reason === null ? '' : $this->text($locale, '؛ '.$reason, '; '.$reason))
            .$this->text($locale, '. وعند الوقف على «'.$word.'»: لا يجري حكم بين الكلمتين.', '. When stopping on "'.$word.'", no cross-word ruling applies.');
        $package = ['schema_version' => 'evidence-package-v1', 'snapshot_identity' => $this->snapshot->retrievalData()['identity'] ?? null, 'items' => $items, 'limitations' => []];
        $body = $this->response('answered', $locale, $answer, $ids, $claims, [], $package);
        $candidateId = $occurrence['candidate_id'] ?? null;

        return ['body' => $body, 'charge' => true, 'context_state' => $this->contextState($reference, is_string($candidateId) ? $candidateId : null, $package, $locale, $context)];
    }

    private function isGeneralRuleQuestion(string $question, array $priorState): bool
    {
        return $priorState === []
            && preg_match('/(?:\b(?:what|explain|define|how does|tell me about)\b|ما|اشرح|وضح|ما هو|ما هي|ما حكم|كيف يكون|شو|ليش|بشرحلي|احكيلي)/iu', $question) === 1
            && preg_match('/(?:\b(?:verse|ayah|surah|word|letter|in the word|at)\b|سورة|آية|اية|كلمة|حرف|في مِن|في من)/iu', $question) !== 1;
    }

    private function focusResultsForQuestion(string $question, array $results): array
    {
        $hint = $this->ruleHint($question);
        if ($hint !== null) {
            $filtered = array_values(array_filter($results, static fn (array $result): bool => str_contains(mb_strtolower((string) ($result['occurrence']['rule']['id'] ?? ''), 'UTF-8'), $hint)));
            if ($filtered !== []) {
                return $filtered;
            }
        }
        if (preg_match('/(?:النون\s+قبل\s+الشين|نون\s+قبل\s+الشين|ن\s+قبل\s+ش|مِن\s+شَرِّ|من\s+شر)/u', $question) === 1) {
            return array_values(array_filter($results, static function (array $result): bool {
                $occurrence = $result['occurrence'] ?? [];
                $target = (string) ($occurrence['target_text'] ?? '');
                $word = (string) ($occurrence['word_text'] ?? '');

                return str_contains((string) ($occurrence['rule']['id'] ?? ''), 'ikhfa-haqiqi-noon')
                    && str_contains($target, 'ن') && str_contains($target, 'ش') && str_contains($word, 'مِن');
            }));
        }

        return $results;
    }

    private function answerLocale(string $question, string $fallback): string
    {
        preg_match_all('/\b(?:what|how|why|when|if|and|the|rule|madd|stop|connect|explain|please|many|does|is|are|in)\b/iu', $question, $english);
        preg_match_all('/\b(?:ما|حكم|النون|نون|قبل|بعد|إذا|وإذا|كيف|كم|هل|اشرح|وضح|وقف|وصل|كلمة|حرف|في|على|من)\b/u', $question, $arabic);
        $en = count($english[0] ?? []);
        $ar = count($arabic[0] ?? []);
        if ($ar > $en) {
            return 'ar';
        }
        if ($en > $ar) {
            return 'en';
        }

        return in_array($fallback, ['ar', 'en'], true) ? $fallback : 'ar';
    }

    private function ruleReason(string $ruleId, array $occurrence, string $locale): ?string
    {
        $target = (string) ($occurrence['target_text'] ?? '');
        if (str_starts_with($ruleId, 'ikhfa-haqiqi-noon')) {
            $followingLetter = $this->followingArabicLetterName($target, $locale);
            if ($followingLetter !== null) {
                return $this->text($locale,
                    'لأن النون الساكنة جاء بعدها حرف '.$followingLetter.($target === '' ? '' : ' في «'.$target.'»'),
                    'because the nun sakinah is followed by '.$followingLetter.($target === '' ? '' : ' in "'.$target.'"'));
            }

            return $this->text($locale,
                'لأن النون الساكنة تسبق حرفاً من حروف الإخفاء'.($target === '' ? '' : ' في «'.$target.'»'),
                'because a nūn sākinah is followed by an ikhfa letter'.($target === '' ? '' : ' in “'.$target.'”'));
        }
        if ($ruleId === 'madd-munfasil.1') {
            return $this->text($locale, 'لأن حرف المد في آخر كلمة والهمزة في أول الكلمة التالية', 'because a madd letter at the end of one word is followed by hamzah at the start of the next');
        }
        if ($ruleId === 'noon-mushaddadah.1') {
            return $this->text($locale, 'لأن النون عليها شدة', 'because the nūn carries a shaddah');
        }

        return null;
    }

    private function answerPlatform(string $question, string $locale, string $role): array
    {
        $facts = $this->platformFacts->findFor($question, $locale, $role);
        if ($facts === []) {
            return $this->simple('unsupported', $locale, $this->text($locale, 'لا أملك معلومة موثقة عن هذا الإجراء. راجع القسم المعني في المنصة.', 'I do not have a verified fact for that workflow. Please check the relevant platform section.'), false);
        }
        $claims = [];
        $ids = [];
        $lines = [];
        $evidenceFacts = [];
        foreach ($facts as $fact) {
            $content = $fact[$locale];
            $ids[] = $fact['id'];
            $lines[] = $content;
            $claims[] = ['type' => 'platform_fact', 'evidence_id' => $fact['id'], 'fact_id' => $fact['id'], 'text' => $content];
            $evidenceFacts[] = ['id' => $fact['id'], 'content' => $content, 'locale' => $locale, 'allowed_roles' => $fact['allowed_roles'], 'version' => $fact['version'], 'sources' => $fact['sources'], 'limitations' => $fact['limitations']];
        }
        $evidence = $this->evidence->assemble([], null, $evidenceFacts);
        $body = $this->response('answered', $locale, implode("\n", $lines), $ids, $claims, [], $evidence);

        return ['body' => $body, 'charge' => true, 'context_state' => []];
    }

    private function contextFromExplicitFollowUp(string $question, array $context, array $priorState): array
    {
        if ($context !== []) {
            return $context;
        }
        $mode = preg_match('/(?:وقف|أقف|اقف|waqf|stop|pause)/iu', $question) ? 'waqf'
            : (preg_match('/(?:وصل|أصل|اصل|wasl|continue)/iu', $question) ? 'wasl' : null);
        if ($mode !== null && is_array($priorState['computed_candidate'] ?? null)) {
            return ['mode' => $mode];
        }
        if ($mode === null || ! is_string($priorState['candidate_id'] ?? null)) {
            return is_array($priorState['explicit_context'] ?? null) ? $priorState['explicit_context'] : [];
        }
        $candidate = $this->retrieval->candidate($priorState['candidate_id']);
        $occurrence = null;
        foreach (($candidate['occurrences'] ?? []) as $item) {
            if (($item['candidate_id'] ?? null) === $priorState['candidate_id'] && ($item['potentially_eligible'] ?? false) === true) {
                $occurrence = $item;
                break;
            }
        }
        $wordSpan = is_array($occurrence['word_span']['span'] ?? null)
            ? $occurrence['word_span']['span']
            : ($occurrence['word_span'] ?? null);
        if (! is_array($occurrence) || ! is_array($wordSpan)
            || ! isset($wordSpan['start_code_point'], $wordSpan['end_code_point'])) {
            return $context;
        }
        if ($mode === 'waqf') {
            return ['stops' => [[
                'surah_number' => $occurrence['surah_number'], 'ayah_number' => $occurrence['ayah_number'],
                'word_span' => [$wordSpan['start_code_point'], $wordSpan['end_code_point']], 'mode' => 'pure_sukoon',
            ]]];
        }
        $verse = $this->snapshot->findVerse($occurrence['surah_number'], $occurrence['ayah_number']);
        if (! is_array($verse)) {
            return $context;
        }
        preg_match_all('/\S+/u', $verse['text_uthmani'], $matches, PREG_OFFSET_CAPTURE);
        $wordSpans = [];
        foreach ($matches[0] as [$word, $byteOffset]) {
            $start = mb_strlen(substr($verse['text_uthmani'], 0, $byteOffset), 'UTF-8');
            $wordSpans[] = [$start, $start + mb_strlen($word, 'UTF-8')];
        }
        $index = array_search([$wordSpan['start_code_point'], $wordSpan['end_code_point']], $wordSpans, true);
        if ($index === false || ! isset($wordSpans[$index + 1])) {
            return $context;
        }

        return ['word_boundaries' => [[
            'surah_number' => $occurrence['surah_number'], 'ayah_number' => $occurrence['ayah_number'],
            'left_word_span' => $wordSpans[$index], 'right_word_span' => $wordSpans[$index + 1], 'mode' => 'wasl',
        ]]];
    }

    private function contextForReference(array $context, int $surahNumber, int $ayahNumber): array
    {
        foreach (['word_boundaries', 'cross_ayah_boundaries', 'stops'] as $key) {
            if (! is_array($context[$key] ?? null)) {
                continue;
            }
            $context[$key] = array_values(array_filter($context[$key], static function (mixed $event) use ($surahNumber, $ayahNumber): bool {
                return is_array($event) && (int) ($event['surah_number'] ?? 0) === $surahNumber
                    && (int) ($event['ayah_number'] ?? 0) === $ayahNumber;
            }));
            if ($context[$key] === []) {
                unset($context[$key]);
            }
        }

        return $context;
    }

    private function contextState(array $reference, ?string $candidateId, array $evidence, string $locale, array $context = []): array
    {
        $focus = null;
        foreach (($evidence['items'] ?? []) as $item) {
            if (($item['kind'] ?? null) === 'reviewed_pilot_occurrence'
                && ($candidateId === null || ($item['candidate_id'] ?? null) === $candidateId)) {
                $focus = $item;
                break;
            }
        }

        return [
            'locale' => $locale,
            'canonical_reference' => ['surah_number' => $reference['surah_number'] ?? null, 'ayah_number' => $reference['ayah_number'] ?? null],
            'candidate_id' => $candidateId,
            'word_text' => $focus['word_text'] ?? null,
            'rule_id' => $focus['rule_id'] ?? null,
            'target_text' => $focus['target_text'] ?? null,
            'word_span' => $focus['word_span'] ?? null,
            'explicit_context' => $context,
            'snapshot_identity' => $evidence['snapshot_identity'] ?? null,
            'last_activity_at' => now()->toIso8601String(),
        ];
    }

    private function response(string $status, string $locale, string $answer, array $evidenceIds, array $claims, array $limitations, array $evidence): array
    {
        $response = ['schema_version' => 'assistant-response-v1', 'status' => $status, 'locale' => $locale, 'answer' => $answer, 'evidence_ids' => array_values(array_unique($evidenceIds)), 'claims' => $claims, 'limitations' => array_values($limitations)];
        $validation = $this->validator->validate($response, $evidence, $locale);
        if (! ($validation['valid'] ?? false)) {
            return $this->simple('knowledge_unavailable', $locale, $this->text($locale, 'تعذّر التحقق من الإجابة. لم أستخدمها.', 'The answer could not be verified, so it was not used.'), false)['body'];
        }

        return $response;
    }

    private function simple(string $status, string $locale, string $answer, bool $charge): array
    {
        return ['body' => ['schema_version' => 'assistant-response-v1', 'status' => $status, 'locale' => $locale, 'answer' => $answer, 'evidence_ids' => [], 'claims' => [], 'limitations' => []], 'charge' => $charge, 'context_state' => []];
    }

    private function isTajweedQuestion(string $question, array $intent, array $priorState = []): bool
    {
        return preg_match('/(?:تجويد|حكم|مد|غنة|إخفاء|اظهار|إظهار|إدغام|اقلاب|إقلاب|قلقلة|تفخيم|ترقيق|tajweed|rule|ruling|nun|nūn|noon|madd|ghunnah|ikhfa|idgham|qalqalah|tafkheem|tarqeeq|وقف|وصل|waqf|wasl)/iu', $question) === 1
            || in_array($intent['primary'] ?? null, ['verse_or_word_question', 'rule_explanation', 'wasl_waqf'], true)
            || (in_array('wasl_waqf', $intent['parts'] ?? [], true))
            || ((($intent['primary'] ?? null) === 'follow_up' || in_array('follow_up', $intent['parts'] ?? [], true))
                && is_string($priorState['candidate_id'] ?? null));
    }

    private function asksForAllRulings(string $question): bool
    {
        return preg_match('/(?:جميع|كل|كلّ|ما الأحكام|ما هي الأحكام|الأحكام الموجودة|all rules|every rule)/iu', $question) === 1;
    }

    private function ruleHint(string $question): ?string
    {
        return match (true) {
            preg_match('/(?:مد|madd)/iu', $question) === 1 => 'madd',
            preg_match('/(?:غنة|ghunnah)/iu', $question) === 1 => 'noon-mushaddadah',
            preg_match('/(?:تفخيم|tafkheem)/iu', $question) === 1 => 'tafkheem',
            preg_match('/(?:قلقلة|qalqalah)/iu', $question) === 1 => 'qalqalah',
            preg_match('/(?:إخفاء|اخفاء|ikhfa)/iu', $question) === 1 => 'ikhfa',
            preg_match('/(?:إظهار|اظهار|izhar)/iu', $question) === 1 => 'izhar',
            preg_match('/(?:إدغام|ادغام|idgham)/iu', $question) === 1 => 'idgham',
            preg_match('/(?:إقلاب|اقلاب|iqlab)/iu', $question) === 1 => 'iqlab',
            preg_match('/(?:\x{062A}\x{0646}\x{0648}\x{064A}\x{0646}|tanween)/iu', $question) === 1 => 'tanween',
            preg_match('/(?:\x{0646}\x{0648}\x{0646}|noon|nun)/iu', $question) === 1 => 'noon',
            default => null,
        };
    }

    private function followingArabicLetterName(string $target, string $locale): ?string
    {
        preg_match_all('/\p{L}/u', $target, $matches);
        $letter = $matches[0][1] ?? null;
        if (! is_string($letter)) {
            return null;
        }

        $names = [
            'ء' => ['ar' => 'الهمزة', 'en' => 'hamzah'], 'ا' => ['ar' => 'الألف', 'en' => 'alif'],
            'ب' => ['ar' => 'الباء', 'en' => 'ba'], 'ت' => ['ar' => 'التاء', 'en' => 'ta'],
            'ث' => ['ar' => 'الثاء', 'en' => 'tha'], 'ج' => ['ar' => 'الجيم', 'en' => 'jeem'],
            'ح' => ['ar' => 'الحاء', 'en' => 'ha'], 'خ' => ['ar' => 'الخاء', 'en' => 'kha'],
            'د' => ['ar' => 'الدال', 'en' => 'dal'], 'ذ' => ['ar' => 'الذال', 'en' => 'dhal'],
            'ر' => ['ar' => 'الراء', 'en' => 'ra'], 'ز' => ['ar' => 'الزاي', 'en' => 'zay'],
            'س' => ['ar' => 'السين', 'en' => 'sin'], 'ش' => ['ar' => 'الشين', 'en' => 'sheen'],
            'ص' => ['ar' => 'الصاد', 'en' => 'sad'], 'ض' => ['ar' => 'الضاد', 'en' => 'dad'],
            'ط' => ['ar' => 'الطاء', 'en' => 'ta'], 'ظ' => ['ar' => 'الظاء', 'en' => 'za'],
            'ع' => ['ar' => 'العين', 'en' => 'ayn'], 'غ' => ['ar' => 'الغين', 'en' => 'ghayn'],
            'ف' => ['ar' => 'الفاء', 'en' => 'fa'], 'ق' => ['ar' => 'القاف', 'en' => 'qaf'],
            'ك' => ['ar' => 'الكاف', 'en' => 'kaf'], 'ل' => ['ar' => 'اللام', 'en' => 'lam'],
            'م' => ['ar' => 'الميم', 'en' => 'meem'], 'ن' => ['ar' => 'النون', 'en' => 'noon'],
            'ه' => ['ar' => 'الهاء', 'en' => 'ha'], 'و' => ['ar' => 'الواو', 'en' => 'waw'],
            'ي' => ['ar' => 'الياء', 'en' => 'ya'],
        ];

        return $names[$letter][$locale] ?? null;
    }

    private function text(string $locale, string $ar, string $en): string
    {
        return $locale === 'en' ? $en : $ar;
    }
}
