<?php

namespace Tests\Unit\AiAssistant;

use App\Services\AiAssistant\ModelDraftValidator;
use App\Services\AiAssistant\Providers\GroqLanguageModelProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class GroqLanguageModelProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ai_assistant.groq.enabled' => true,
            'ai_assistant.groq.api_key' => 'test-only-secret',
            'ai_assistant.groq.model' => 'qwen/qwen3.8-27b',
            'ai_assistant.groq.output_tokens' => 320,
        ]);
    }

    public function test_it_sends_strict_json_schema_and_only_minimal_synthetic_context(): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode($this->draft(), JSON_THROW_ON_ERROR)]]]], 200)]);

        $draft = app(GroqLanguageModelProvider::class)->draft([
            'question' => 'شو حكم النون قبل الميم؟',
            'locale' => 'ar',
            'intent' => 'ambiguous',
            'conversation_context' => [
                'prior_intent' => 'follow_up', 'reference_text' => 'مِن شَرِّ', 'target_text' => 'نون',
                'context_mode' => 'follow_up', 'pending_clarification' => 'هل تقصد النون؟',
                'account_email' => 'private@example.test', 'reviewer_note' => 'internal',
            ],
        ], ['items' => [['evidence_id' => 'secret-evidence', 'text' => 'not for Groq']]]);

        $this->assertSame('verse_or_word_question', $draft['intent']);
        Http::assertSent(function ($request): bool {
            $body = $request->data();
            $serialized = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            return $request->url() === 'https://api.groq.com/openai/v1/chat/completions'
                && $body['model'] === 'qwen/qwen3.8-27b'
                && $body['reasoning_effort'] === 'none'
                && $body['reasoning_format'] === 'hidden'
                && $body['response_format']['json_schema']['strict'] === true
                && $body['max_completion_tokens'] === 320
                && str_contains($serialized, 'مِن شَرِّ')
                && ! str_contains($serialized, 'secret-evidence')
                && ! str_contains($serialized, 'private@example.test')
                && ! str_contains($serialized, 'reviewer_note');
        });
    }

    public function test_it_does_not_call_groq_when_disabled_or_key_is_missing(): void
    {
        Http::fake();
        config(['ai_assistant.groq.enabled' => false]);
        try {
            app(GroqLanguageModelProvider::class)->draft(['question' => 'x'], []);
            $this->fail('Expected disabled provider to throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Groq provider is disabled.', $exception->getMessage());
        }

        config(['ai_assistant.groq.enabled' => true, 'ai_assistant.groq.api_key' => null]);
        try {
            app(GroqLanguageModelProvider::class)->draft(['question' => 'x'], []);
            $this->fail('Expected missing key to throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Groq API key is not configured.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_it_is_restricted_to_local_or_testing_environments(): void
    {
        Http::fake();
        $this->app['env'] = 'production';
        try {
            app(GroqLanguageModelProvider::class)->draft(['question' => 'synthetic', 'locale' => 'en'], []);
            $this->fail('Expected production environment to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Groq provider is restricted to local controlled evaluation.', $exception->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }
        Http::assertNothingSent();
    }

    public function test_it_fails_closed_on_malformed_json_and_rate_limit_without_retry(): void
    {
        Http::fakeSequence('api.groq.com/*')
            ->push(['choices' => [['message' => ['content' => '{bad']]]], 200)
            ->push(['error' => ['message' => 'private upstream detail']], 429);

        try {
            app(GroqLanguageModelProvider::class)->draft(['question' => 'synthetic', 'locale' => 'en'], []);
            $this->fail('Expected malformed JSON to throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Groq returned malformed JSON.', $exception->getMessage());
        }
        try {
            app(GroqLanguageModelProvider::class)->draft(['question' => 'synthetic', 'locale' => 'en'], []);
            $this->fail('Expected rate limit to throw.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Groq rate limit reached; no retry was attempted.', $exception->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_model_understanding_is_validated_and_never_grants_unknown_evidence(): void
    {
        $validator = app(ModelDraftValidator::class);
        $valid = $validator->validate($this->draft(), ['items' => []], 'ar');
        $this->assertTrue($valid['valid']);

        $invalid = $this->draft();
        $invalid['understanding']['context_mode'] = 'invented_mode';
        $this->assertFalse($validator->validate($invalid, ['items' => []], 'ar')['valid']);

        $invalid = $this->draft();
        $invalid['segments'] = [['kind' => 'explanation', 'text' => 'claim', 'evidence_ids' => ['not-allowlisted']]];
        $this->assertSame('unknown_evidence_id', $validator->validate($invalid, ['items' => []], 'ar')['reason']);
    }

    private function draft(): array
    {
        return [
            'schema_version' => 'assistant-draft-v1', 'status' => 'answered',
            'intent' => 'verse_or_word_question', 'locale' => 'ar', 'segments' => [], 'limitations' => [],
            'understanding' => [
                'reference_text' => 'مِن شَرِّ', 'target_text' => 'النون', 'context_mode' => 'new_question',
                'needs_clarification' => false, 'clarification_focus' => null,
            ],
        ];
    }
}
