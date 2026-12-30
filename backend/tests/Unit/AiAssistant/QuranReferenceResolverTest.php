<?php

namespace Tests\Unit\AiAssistant;

use App\Services\AiAssistant\QuranReferenceResolver;
use App\Services\AiAssistant\SurahNameMap;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use Tests\TestCase;

class QuranReferenceResolverTest extends TestCase
{
    public function test_name_map_covers_all_114_surahs_and_each_approved_alias_is_unique(): void
    {
        $map = app(SurahNameMap::class);
        $this->assertSame(['valid' => true, 'count' => 114, 'version' => 'surah-name-map-v1'], $map->coverage());
        foreach ($map->records() as $record) {
            foreach (array_merge([$record['arabic'], $record['english']], $record['aliases']) as $name) {
                $matches = $map->resolve($name);
                $this->assertCount(1, $matches, 'Surah alias must resolve uniquely: '.$name);
                $this->assertSame($record['number'], $matches[0]['number']);
            }
        }
    }

    public function test_all_surah_numbers_and_reviewed_names_resolve_to_verified_verse_one(): void
    {
        $resolver = app(QuranReferenceResolver::class);
        foreach (app(SurahNameMap::class)->records() as $record) {
            $number = $resolver->resolve('Surah '.$record['number'].' ayah 1');
            $arabic = $resolver->resolve('سورة '.$record['arabic'].' آية 1');
            $english = $resolver->resolve('Surah '.$record['english'].' verse 1');
            $this->assertSame('resolved', $number['status']);
            $this->assertSame($record['number'], $number['surah_number']);
            $this->assertSame('resolved', $arabic['status']);
            $this->assertSame($record['number'], $arabic['surah_number']);
            $this->assertSame('resolved', $english['status']);
            $this->assertSame($record['number'], $english['surah_number']);
        }
    }

    public function test_exact_and_unvocalized_text_keep_original_source_offsets(): void
    {
        $snapshot = app(KnowledgeSnapshot::class);
        $verse = $snapshot->findVerse(108, 1);
        $resolver = app(QuranReferenceResolver::class);
        $exact = $resolver->matchVerseText($verse['text_uthmani']);
        $unvocalized = preg_replace('/[\x{0640}\p{Mn}\p{Me}]/u', '', $verse['text_uthmani']);
        $normalized = $resolver->matchVerseText($unvocalized);
        $this->assertSame('resolved', $exact['status']);
        $this->assertSame(108, $exact['surah_number']);
        $this->assertSame(1, $exact['ayah_number']);
        $this->assertSame('resolved', $normalized['status']);
        $match = $normalized['matches'][0];
        $this->assertSame($verse['text_uthmani'], KnowledgeSnapshot::sliceCodePoints($verse['text_uthmani'], $match['start_code_point'], $match['end_code_point']));
    }

    public function test_repeated_text_requests_clarification_instead_of_guessing(): void
    {
        $result = app(QuranReferenceResolver::class)->matchVerseText('الله');
        $this->assertSame('ambiguous', $result['status']);
        $this->assertGreaterThan(1, $result['match_count']);
    }

    public function test_normalized_phrase_search_does_not_match_inside_a_longer_quran_word(): void
    {
        $result = app(QuranReferenceResolver::class)->matchVerseText(
            "\u{0645}\u{0650}\u{0646} \u{0628}\u{064E}\u{0639}\u{0652}\u{062F}\u{0650}",
        );

        $this->assertSame('ambiguous', $result['status']);
        $this->assertNotContains('16:91', array_map(
            static fn (array $match): string => $match['surah_number'].':'.$match['ayah_number'],
            $result['matches'],
        ));
        $this->assertGreaterThan(0, $result['match_count']);
    }

    public function test_arabic_natural_question_extracts_quran_phrase_without_rewriting_source(): void
    {
        $result = app(QuranReferenceResolver::class)->resolve('ما حكم النون قبل الشين في مِن شَرِّ؟');

        $this->assertSame('ambiguous', $result['status']);
        $this->assertGreaterThan(1, $result['match_count']);
        $this->assertSame('مِن شَرِّ', $result['matches'][0]['exact_text']);
        $verse = app(KnowledgeSnapshot::class)->findVerse($result['matches'][0]['surah_number'], $result['matches'][0]['ayah_number']);
        $this->assertSame($result['matches'][0]['exact_text'], KnowledgeSnapshot::sliceCodePoints($verse['text_uthmani'], $result['matches'][0]['start_code_point'], $result['matches'][0]['end_code_point']));
    }

    public function test_local_reference_resolution_finds_unquoted_phrase_after_arabic_question_text(): void
    {
        $resolver = app(QuranReferenceResolver::class);
        $cases = [
            'لا أقسم بيوم القيامة شو الحكم في لا أقسم؟',
            'شو حكم النون الساكنة بمن شر؟',
            'شو حكم النون الساكنة في مِن شَرِّ؟',
        ];

        foreach ($cases as $question) {
            $result = $resolver->resolve($question);
            $this->assertContains($result['status'], ['resolved', 'ambiguous'], $question);
            $this->assertSame('verified_quran_text', $result['method']);
            $this->assertNotEmpty($result['matches']);
            foreach ($result['matches'] as $match) {
                $verse = app(KnowledgeSnapshot::class)->findVerse($match['surah_number'], $match['ayah_number']);
                $this->assertSame(
                    $match['exact_text'],
                    KnowledgeSnapshot::sliceCodePoints($verse['text_uthmani'], $match['start_code_point'], $match['end_code_point']),
                );
            }
        }
    }

    public function test_saved_groq_reference_failures_replay_against_local_full_quran_search_without_network(): void
    {
        $path = base_path('../reports/groq-free-evaluation-raw.json');
        $saved = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $cases = collect($saved['cases'] ?? [])->keyBy('id');
        $replay = [
            'ar-qiyamah-phrase' => 'لا أقسم بيوم القيامة شو الحكم في لا أقسم؟',
            'jo-unvocalized-phrase' => 'شو حكم النون الساكنة بمن شر؟',
            'ar-letter-position' => 'في مِن شَرِّ، أي حرف سبب الحكم؟',
            'ar-all-rulings' => 'ما الأحكام التجويدية في لا أقسم بيوم القيامة؟',
        ];

        foreach ($replay as $caseId => $question) {
            $this->assertArrayHasKey($caseId, $cases);
            $result = app(QuranReferenceResolver::class)->resolve($question);
            $this->assertContains($result['status'], ['resolved', 'ambiguous'], $caseId);
            $this->assertSame('verified_quran_text', $result['method']);
            $this->assertNotEmpty($result['matches']);
        }
    }

    public function test_invalid_numeric_reference_and_unavailable_juz_map_are_not_guessed(): void
    {
        $resolver = app(QuranReferenceResolver::class);
        $this->assertSame('invalid_reference', $resolver->resolve('Surah 115 ayah 1')['status']);
        $this->assertSame('not_found', $resolver->resolve('Juz 30 ayah 1')['status']);
    }
}
