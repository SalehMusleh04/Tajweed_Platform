<?php

return [
    'enabled' => env('AI_ASSISTANT_ENABLED', false),
    'llm_enabled' => env('AI_LLM_ENABLED', false),
    'provider' => env('AI_ASSISTANT_PROVIDER', 'mock'),
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'qwen3:4b-instruct'),
        'connect_timeout_seconds' => (int) env('OLLAMA_CONNECT_TIMEOUT_SECONDS', 2),
        'timeout_seconds' => (int) env('OLLAMA_TIMEOUT_SECONDS', 45),
        'context_size' => (int) env('OLLAMA_CONTEXT_SIZE', 4096),
        'output_tokens' => (int) env('OLLAMA_OUTPUT_TOKENS', 384),
    ],
    'groq' => [
        'enabled' => env('GROQ_ENABLED', false),
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'qwen/qwen3.8-27b'),
        'connect_timeout_seconds' => (int) env('GROQ_CONNECT_TIMEOUT_SECONDS', 5),
        'timeout_seconds' => (int) env('GROQ_TIMEOUT_SECONDS', 20),
        'output_tokens' => (int) env('GROQ_OUTPUT_TOKENS', 320),
        'evaluation_request_limit' => 20,
    ],
    'guest_limit' => 3,
    'guest_context_ttl_minutes' => 30,
    'idempotency_ttl_minutes' => 1440,
    'reservation_lease_seconds' => 120,
    'maximum_question_length' => 2000,
    'maximum_response_length' => 4000,
    'minimum_student_age' => 12,
];
