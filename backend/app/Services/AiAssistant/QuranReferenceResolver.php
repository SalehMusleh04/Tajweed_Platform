<?php

namespace App\Services\AiAssistant;

use App\Services\AiKnowledge\KnowledgeSnapshot;

final class QuranReferenceResolver
{
    private const LETTERS = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه'];

    private array $searchText = [];

    public function __construct(private readonly KnowledgeSnapshot $snapshot, private readonly SurahNameMap $names) {}

    public function resolve(string $question, array $context = []): array
    {
        if (preg_match('/(?:^|[^0-9])([0-9]{1,3})\s*[:\/]\s*([0-9]{1,3})(?:[^0-9]|$)/u', $question, $match)) {
            return $this->verify((int) $match[1], (int) $match[2], 'numeric_reference');
        }
        $digits = strtr($question, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
        if (preg_match('/(?:surah|sura|سورة)\s*([0-9]{1,3})\s*(?:ayah|verse|آية|اية)\s*([0-9]{1,3})/iu', $digits, $match)) {
            return $this->verify((int) $match[1], (int) $match[2], 'numeric_reference');
        }
        if (preg_match('/(?:surah|sura|سورة)\s*(.+?)\s*(?:ayah|verse|آية|اية)\s*([0-9]{1,3})/iu', $question, $match)) {
            $matches = $this->names->resolve(trim($match[1]));
            if (count($matches) === 1) {
                return $this->verify((int) $matches[0]['number'], (int) $match[2], 'reviewed_surah_name');
            }
            if (count($matches) > 1) {
                return ['status' => 'ambiguous', 'candidates' => $matches, 'reason' => 'surah_name_collision'];
            }
        }

        $text = $this->extractReferenceText($question);
        $ambiguousPhrase = null;
        if ($text !== null) {
            $matched = $this->matchVerseText($text);
            if (($matched['status'] ?? null) === 'resolved') {
                return $matched;
            }
            if (($matched['status'] ?? null) === 'ambiguous') {
                if (preg_match('/\s/u', trim($text)) === 1 && $this->asksAboutAnExplicitPhrase($question)) {
                    return $matched;
                }
                $ambiguousPhrase = $matched;
            }
        }
        $localCandidate = $this->extractLocalPhraseCandidate($question);
        if ($localCandidate !== null) {
            $matched = $this->matchVerseText($localCandidate);
            if (($matched['status'] ?? null) === 'resolved') {
                return $matched;
            }
            if (($matched['status'] ?? null) === 'ambiguous') {
                if (preg_match('/\s/u', trim($localCandidate)) === 1 && $this->asksAboutAnExplicitPhrase($question)) {
                    return $matched;
                }
                $ambiguousPhrase = $matched;
            }
        }

        // A new, explicit Quran phrase takes precedence over the previous turn's
        // reference. Inherit only when this turn does not resolve its own phrase.
        $inherited = $context['canonical_reference'] ?? null;
        if (is_array($inherited) && isset($inherited['surah_number'], $inherited['ayah_number'])) {
            $verified = $this->verify((int) $inherited['surah_number'], (int) $inherited['ayah_number'], 'validated_conversation_context');
            if ($verified['status'] === 'resolved') {
                return $verified;
            }
        }

        if (is_array($ambiguousPhrase)) {
            return $ambiguousPhrase;
        }

        return ['status' => 'not_found', 'reason' => $text === null ? 'reference_not_explicit' : 'no_quran_phrase_found'];
    }

    public function verify(int $surah, int $ayah, string $method): array
    {
        $verse = $this->snapshot->findVerse($surah, $ayah);
        if ($verse === null) {
            return ['status' => 'invalid_reference', 'surah_number' => $surah, 'ayah_number' => $ayah];
        }

        return ['status' => 'resolved', 'method' => $method, 'surah_number' => $surah, 'ayah_number' => $ayah, 'verse' => $verse];
    }

    private function asksAboutAnExplicitPhrase(string $question): bool
    {
        return preg_match('/["«].+["»]/u', $question) === 1
            || preg_match('/(?:\x{0645}\x{0627}\s+\x{062D}\x{0643}\x{0645}|\x{0634}\x{0648}\s+\x{062D}\x{0643}\x{0645}|\x{0645}\x{0627}\s+\x{0627}\x{0644}\x{062D}\x{0643}\x{0645}|what\s+(?:is\s+)?(?:the\s+)?rule)/iu', $question) === 1;
    }

    public function matchVerseText(string $input): array
    {
        $data = $this->snapshot->validate();
        if (($data['sources']['quran']['status'] ?? null) !== 'valid') {
            return ['status' => 'knowledge_unavailable'];
        }
        $input = trim($input);
        if ($input === '') {
            return ['status' => 'not_found'];
        }
        $verses = $data['quran']['verses'];
        $matches = $this->findExact($input, $verses);
        if ($matches === []) {
            $needle = $this->normalizeWithMap($input)['text'];
            if ($needle !== '') {
                $matches = $this->findNormalized($needle, $verses);
            }
        }
        if (count($matches) === 1) {
            return ['status' => 'resolved', 'method' => 'verified_quran_text', 'matches' => $matches, 'surah_number' => $matches[0]['surah_number'], 'ayah_number' => $matches[0]['ayah_number']];
        }
        if (count($matches) > 1) {
            return ['status' => 'ambiguous', 'method' => 'verified_quran_text', 'matches' => array_slice($matches, 0, 100), 'match_count' => count($matches), 'truncated' => count($matches) > 100];
        }

        return ['status' => 'not_found', 'reason' => 'no_exact_or_normalized_quran_text_match'];
    }

    /** @return array{ text:string, map:array<int,array{start:int,end:int}> } */
    private function normalizeWithMap(string $value): array
    {
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $normalized = '';
        $map = [];
        foreach ($characters as $index => $character) {
            if (preg_match('/^\s$/u', $character) === 1) {
                if ($normalized !== '' && ! str_ends_with($normalized, ' ')) {
                    $normalized .= ' ';
                    $map[] = ['start' => $index, 'end' => $index + 1];
                }

                continue;
            }
            if (preg_match('/[\x{0640}\p{Mn}\p{Me}]/u', $character)) {
                continue;
            }
            $replacement = strtr($character, self::LETTERS);
            $replacementCharacters = preg_split('//u', $replacement, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($replacementCharacters as $replacementCharacter) {
                if (preg_match('/[\p{L}\p{N}]/u', $replacementCharacter)) {
                    $normalized .= mb_strtolower($replacementCharacter, 'UTF-8');
                    $end = $index + 1;
                    while (isset($characters[$end]) && preg_match('/[\x{0640}\p{Mn}\p{Me}]/u', $characters[$end])) {
                        $end++;
                    }
                    $map[] = ['start' => $index, 'end' => $end];
                }
            }
        }

        return ['text' => $normalized, 'map' => $map];
    }

    private function findExact(string $needle, array $verses): array
    {
        $matches = [];
        foreach ($verses as $key => $verse) {
            $source = $verse['text_uthmani'] ?? '';
            $offset = 0;
            while (($position = mb_strpos($source, $needle, $offset, 'UTF-8')) !== false) {
                $length = mb_strlen($needle, 'UTF-8');
                $matches[] = ['surah_number' => $verse['surah_number'], 'ayah_number' => $verse['ayah_number'], 'start_code_point' => $position, 'end_code_point' => $position + $length, 'exact_text' => $needle];
                $offset = $position + max(1, $length);
            }
        }

        return $matches;
    }

    private function findNormalized(string $needle, array $verses): array
    {
        $matches = [];
        foreach ($verses as $key => $verse) {
            $source = $verse['text_uthmani'] ?? '';
            // Build the expensive source offset map only for potential matches.
            if (($this->searchText[$key]['source'] ?? null) !== $source) {
                $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', str_replace("\u{0640}", '', $source));
                $this->searchText[$key] = [
                    'source' => $source,
                    'text' => $text === null ? null : preg_replace('/\s+/u', ' ', mb_strtolower(strtr($text, self::LETTERS), 'UTF-8')),
                ];
            }
            $searchable = $this->searchText[$key]['text'];
            if ($searchable !== null && ! str_contains($searchable, $needle)) {
                continue;
            }
            $normalized = $this->normalizeWithMap($source);
            $offset = 0;
            while (($position = mb_strpos($normalized['text'], $needle, $offset, 'UTF-8')) !== false) {
                $length = mb_strlen($needle, 'UTF-8');
                $first = $normalized['map'][$position] ?? null;
                $last = $normalized['map'][$position + $length - 1] ?? null;
                $before = $position > 0 ? mb_substr($normalized['text'], $position - 1, 1, 'UTF-8') : '';
                $after = mb_substr($normalized['text'], $position + $length, 1, 'UTF-8');
                $startsAtWordBoundary = $before === '' || preg_match('/[\p{L}\p{N}]/u', $before) !== 1;
                $endsAtWordBoundary = $after === '' || preg_match('/[\p{L}\p{N}]/u', $after) !== 1;
                if ($first !== null && $last !== null && $startsAtWordBoundary && $endsAtWordBoundary) {
                    $start = $first['start'];
                    $end = $last['end'];
                    $matches[] = ['surah_number' => $verse['surah_number'], 'ayah_number' => $verse['ayah_number'], 'start_code_point' => $start, 'end_code_point' => $end, 'exact_text' => KnowledgeSnapshot::sliceCodePoints($source, $start, $end), 'match_mode' => 'diacritics_removed_search_with_source_mapping'];
                }
                $offset = $position + max(1, $length);
            }
        }

        return $matches;
    }

    private function extractReferenceText(string $question): ?string
    {
        if (preg_match('/[“"«](.+?)[”"»]/u', $question, $match)) {
            return trim($match[1]);
        }
        // In a natural question, isolate the quoted word or short Quranic phrase
        // after a linguistic cue instead of trying to match the whole sentence.
        if (preg_match('/(?:في\s+(?:كلمة\s+)?|بكلمة\s+|على\s+كلمة\s+|in\s+(?:the\s+)?(?:word\s+)?)([\p{Arabic}\p{Mn}\p{Me}\x{0640}\x{06D6}-\x{06ED}\s]{2,80}?)(?:[؟?!.,؛]|\s+(?:وما|وإذا|ثم|and|what|how)\b|$)/iu', trim($question), $match)) {
            $excerpt = preg_replace('/[\s؟?!.,؛]+$/u', '', trim($match[1])) ?? trim($match[1]);
            if (preg_match('/\A(?:الآية|آية|ايه|القرآن|قرآن)\z/u', $excerpt) === 1) {
                return null;
            }
            if (mb_strlen($excerpt, 'UTF-8') >= 2) {
                return $excerpt;
            }
        }
        if (preg_match('/(?:في قوله|في الآية|الآية|في|in the verse|in verse|verse|in)\s+([\p{Arabic}\p{Mn}\p{Me}\sـۖۗۚۛ۞]+)$/iu', trim($question), $match)) {
            $excerpt = preg_replace('/[\s؟?!.,؛]+$/u', '', trim($match[1])) ?? trim($match[1]);
            if (preg_match('/\A(?:الآية|آية|ايه|القرآن|قرآن)\z/u', $excerpt) === 1) {
                return null;
            }

            return $excerpt;
        }
        $trimmed = trim($question);
        if (preg_match('/\A[\p{Arabic}\p{Mn}\p{Me}\sـۖۗۚۛ۞]+\z/u', $trimmed)
            && preg_match('/(?:ما|حكم|حرف|كلمة|قبل|بعد|إذا|وإذا|كيف|كم|هل|اشرح|وضح)/u', $trimmed) !== 1
            && mb_strlen($trimmed, 'UTF-8') <= 80) {
            return $trimmed;
        }

        return null;
    }

    /**
     * Finds only multiword literal excerpts already present in the question.
     * Candidate text is still checked against the pinned Quran snapshot below;
     * this never rewrites source text or offsets.
     */
    private function extractLocalPhraseCandidate(string $question): ?string
    {
        $clean = preg_replace('/[?!.,،؛:]+/u', ' ', $question) ?? $question;
        $words = preg_split('/\s+/u', trim($clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $arabicWords = array_values(array_filter($words, static fn (string $word): bool => preg_match('/\p{Arabic}/u', $word) === 1));
        for ($width = min(6, count($arabicWords)); $width >= 2; $width--) {
            $suffix = array_slice($arabicWords, -$width);
            $candidates = [implode(' ', $suffix)];
            $stripped = $suffix;
            foreach ($stripped as $index => $word) {
                if (preg_match('/\Aب([\p{Arabic}][\p{Arabic}\p{Mn}\p{Me}\x{0640}]*)\z/u', $word, $match) === 1
                    && mb_strlen($match[1], 'UTF-8') >= 2) {
                    $stripped[$index] = $match[1];
                }
            }
            $candidates[] = implode(' ', $stripped);
            foreach (array_unique($candidates) as $candidate) {
                $matched = $this->matchVerseText($candidate);
                if (in_array($matched['status'] ?? null, ['resolved', 'ambiguous'], true)) {
                    return $candidate;
                }
            }
        }
        $questionTerms = ['شو', 'ما', 'ماذا', 'أي', 'حكم', 'الحكم', 'الأحكام', 'التجويد', 'التجويدي', 'التجويدية', 'النون', 'نون', 'الساكنة', 'ساكنة', 'حرف', 'الحرف', 'سبب', 'قبل', 'بعد', 'كم', 'حركة', 'حركات', 'الغنة', 'غنة', 'المد', 'مد', 'المنفصل', 'الطبيعي', 'الآية', 'اية', 'سورة', 'في', 'على', 'عن', 'ليش', 'كيف', 'إذا', 'اذا', 'وقف', 'وصل'];
        $variants = [];
        foreach ($words as $word) {
            if (preg_match('/\p{Arabic}/u', $word) !== 1) {
                continue;
            }
            if (in_array($word, $questionTerms, true)) {
                continue;
            }
            $variants[0][] = $word;
            // Search-only alternate spelling: attached Arabic preposition ب.
            if (preg_match('/\Aب([\p{Arabic}][\p{Arabic}\p{Mn}\p{Me}\x{0640}]*)\z/u', $word, $match) === 1
                && mb_strlen($match[1], 'UTF-8') >= 2) {
                $variants[1] = $variants[1] ?? $variants[0];
                $variants[1][count($variants[1]) - 1] = $match[1];
            } elseif (isset($variants[1])) {
                $variants[1][] = $word;
            }
        }
        $matchesByWidth = [];
        foreach ($variants as $sequence) {
            $maxWidth = min(6, count($sequence));
            for ($width = 2; $width <= $maxWidth; $width++) {
                for ($start = 0; $start + $width <= count($sequence); $start++) {
                    $candidate = implode(' ', array_slice($sequence, $start, $width));
                    if (mb_strlen($candidate, 'UTF-8') < 4) {
                        continue;
                    }
                    $match = $this->matchVerseText($candidate);
                    if (in_array($match['status'] ?? null, ['resolved', 'ambiguous'], true)) {
                        $matchesByWidth[$width][$candidate] = true;
                    }
                }
            }
        }
        if ($matchesByWidth === []) {
            return null;
        }
        krsort($matchesByWidth);
        $bestCandidates = array_keys(reset($matchesByWidth));

        return count($bestCandidates) === 1 ? $bestCandidates[0] : null;
    }
}
