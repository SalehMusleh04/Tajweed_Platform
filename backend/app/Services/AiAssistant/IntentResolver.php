<?php

namespace App\Services\AiAssistant;

use App\Enums\AssistantIntent;

/** Bounded heuristic classifier. It reports uncertainty rather than claiming natural-language coverage. */
final class IntentResolver
{
    public function resolve(string $question, string $locale, ?array $context = null): array
    {
        $text = mb_strtolower(trim($question), 'UTF-8');
        $parts = [];
        if (preg_match('/\A(?:ما هو التجويد|ما معنى التجويد|ما المقصود بالتجويد|what is tajweed|define tajweed)\??\z/iu', $text)) {
            return ['status' => 'resolved', 'primary' => AssistantIntent::GeneralTajweed->value, 'parts' => [AssistantIntent::GeneralTajweed->value], 'confidence' => 'bounded_heuristic'];
        }
        if (preg_match('/(?:حجز|احجز|إلغاء|الغاء|إعادة جدولة|اعادة جدولة|اشتراك|دفع|المعلم|المعلمين|المنهج|المستوى|لوحة التحكم|الملف الشخصي|التقدم|book|booking|cancel|reschedul|subscription|payment|teacher|curriculum|level|dashboard|profile|progress)/iu', $text)) {
            $parts[] = AssistantIntent::PlatformUsage->value;
        }
        if (preg_match('/(?:تجويد|حكم|مد|غنة|إخفاء|اظهار|إظهار|إدغام|اقلاب|إقلاب|قلقلة|تفخيم|ترقيق|tajweed|rule|madd|ghunnah|ikhfa|idgham|qalqalah|tafkheem|tarqeeq)/iu', $text)) {
            $parts[] = AssistantIntent::VerseOrWordQuestion->value;
        }
        if (preg_match('/(?:ما معنى|اشرح|شرح|ما هو حكم|تعريف|what does|explain|what is the rule|meaning of)/iu', $text)) {
            $parts[] = AssistantIntent::RuleExplanation->value;
        }
        if (preg_match('/(?:سورة|آية|اية|قرآن|القرآن|quran|surah|ayah|verse)/iu', $text)) {
            $parts[] = AssistantIntent::QuranLookup->value;
        }
        if (preg_match('/(?:وصل|وقف|أقف|اقف|الوقف|الوصل|wasl|waqf|stop|continue|pause)/iu', $text)) {
            $parts[] = AssistantIntent::WaslWaqf->value;
        }
        if ($context !== null && preg_match('/\A(?:وكم|وإذا|وماذا|وكيف|كم|وهل|and how|how many|what about|if i|when i)/iu', $text)) {
            $parts[] = AssistantIntent::FollowUp->value;
        }
        $parts = array_values(array_unique($parts));
        if (count($parts) > 1) {
            return ['status' => 'resolved', 'primary' => 'multi_intent', 'parts' => $parts, 'confidence' => 'bounded_heuristic'];
        }
        if (count($parts) === 1) {
            return ['status' => 'resolved', 'primary' => $parts[0], 'parts' => $parts, 'confidence' => 'bounded_heuristic'];
        }
        if (preg_match('/(?:hello|hi|مرحبا|السلام عليكم|شكرا|شكراً)/iu', $text)) {
            return ['status' => 'unsupported', 'primary' => AssistantIntent::Unsupported->value, 'parts' => [], 'confidence' => 'bounded_heuristic'];
        }
        if (preg_match('/(?:weather|recipe|medical|diagnos|programming|code|رياضة|طقس|طب|وصفة|سياسة|كرة القدم)/iu', $text)) {
            return ['status' => 'out_of_scope', 'primary' => AssistantIntent::OutOfScope->value, 'parts' => [], 'confidence' => 'bounded_heuristic'];
        }

        return ['status' => 'ambiguous', 'primary' => AssistantIntent::Ambiguous->value, 'parts' => [], 'confidence' => 'insufficient_signal'];
    }
}
