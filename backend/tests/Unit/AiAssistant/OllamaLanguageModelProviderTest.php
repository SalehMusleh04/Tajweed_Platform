<?php

namespace Tests\Unit\AiAssistant;

use App\Services\AiAssistant\Providers\OllamaLanguageModelProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class OllamaLanguageModelProviderTest extends TestCase
{
    public function test_it_posts_a_bounded_structured_request_and_parses_json(): void
    {
        config(['ai_assistant.ollama.base_url' => 'http://127.0.0.1:11434', 'ai_assistant.ollama.model' => 'qwen3:4b-instruct']);
        Http::fake(['127.0.0.1:11434/api/chat' => Http::response(['message' => ['content' => json_encode([
            'schema_version' => 'assistant-draft-v1', 'status' => 'answered', 'intent' => 'verse_or_word_question', 'locale' => 'en',
            'segments' => [['kind' => 'explanation', 'text' => 'candidate', 'evidence_ids' => ['quran:108:1']]], 'limitations' => [],
        ], JSON_THROW_ON_ERROR)]], 200)]);

        $draft = app(OllamaLanguageModelProvider::class)->draft(['question' => 'What is shown?', 'locale' => 'en'], [
            'items' => [['evidence_id' => 'quran:108:1', 'text_uthmani' => 'synthetic fixture']],
        ]);

        $this->assertSame('assistant-draft-v1', $draft['schema_version']);
        Http::assertSent(fn ($request): bool => $request->url() === 'http://127.0.0.1:11434/api/chat'
            && $request['model'] === 'qwen3:4b-instruct'
            && $request['stream'] === false
            && $request['options']['num_predict'] === 384);
    }

    public function test_it_rejects_non_loopback_endpoints(): void
    {
        config(['ai_assistant.ollama.base_url' => 'http://example.invalid:11434']);
        $this->expectException(RuntimeException::class);
        app(OllamaLanguageModelProvider::class)->draft(['question' => 'x', 'locale' => 'en'], ['items' => []]);
    }

    public function test_it_rejects_malformed_model_json(): void
    {
        config(['ai_assistant.ollama.base_url' => 'http://127.0.0.1:11434']);
        Http::fake(['127.0.0.1:11434/api/chat' => Http::response(['message' => ['content' => '{bad']], 200)]);
        $this->expectException(RuntimeException::class);
        app(OllamaLanguageModelProvider::class)->draft(['question' => 'x', 'locale' => 'en'], ['items' => []]);
    }

    public function test_it_propagates_connection_failures_for_deterministic_fallback(): void
    {
        config(['ai_assistant.ollama.base_url' => 'http://127.0.0.1:11434', 'ai_assistant.ollama.timeout_seconds' => 1]);
        Http::fake(['127.0.0.1:11434/api/chat' => Http::failedConnection()]);
        $this->expectException(ConnectionException::class);
        app(OllamaLanguageModelProvider::class)->draft(['question' => 'x', 'locale' => 'en'], ['items' => []]);
    }
}
