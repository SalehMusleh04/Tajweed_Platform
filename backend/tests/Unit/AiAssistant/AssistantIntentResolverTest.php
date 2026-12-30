<?php

namespace Tests\Unit\AiAssistant;

use App\Services\AiAssistant\IntentResolver;
use Tests\TestCase;

class AssistantIntentResolverTest extends TestCase
{
    public function test_bounded_arabic_and_english_intent_cases(): void
    {
        $resolver = app(IntentResolver::class);
        $this->assertSame('platform_usage', $resolver->resolve('كيف أراجع اشتراكي؟', 'ar')['primary']);
        $this->assertSame('platform_usage', $resolver->resolve('Where do I see my payments?', 'en')['primary']);
        $mixed = $resolver->resolve('ما حكم المد في سورة الكوثر آية 1؟', 'ar');
        $this->assertSame('multi_intent', $mixed['primary']);
        $this->assertContains('verse_or_word_question', $mixed['parts']);
        $this->assertContains('quran_lookup', $mixed['parts']);
        $this->assertSame('quran_lookup', $resolver->resolve('Show verse 108:1', 'en')['primary']);
        $this->assertSame('ambiguous', $resolver->resolve('please help me', 'en')['primary']);
        $this->assertSame('unsupported', $resolver->resolve('hello', 'en')['primary']);
        $this->assertSame('out_of_scope', $resolver->resolve('What is the weather?', 'en')['primary']);
    }
}
