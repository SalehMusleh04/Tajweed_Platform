<?php

namespace App\Services\AiAssistant\Providers;

use App\Services\AiAssistant\Contracts\LanguageModelProvider;

/** Test-only deterministic fake. It does not call a remote model or infer facts. */
final class MockLanguageModelProvider implements LanguageModelProvider
{
    public function __construct(private readonly array $draft = []) {}

    public function draft(array $request, array $evidence): array
    {
        return $this->draft ?: [
            'schema_version' => 'assistant-draft-v1',
            'status' => 'answered',
            'intent' => 'general_tajweed',
            'locale' => $request['locale'] ?? 'ar',
            'segments' => [[
                'kind' => 'explanation',
                'text' => $request['locale'] === 'en'
                    ? 'The verified evidence is available below.'
                    : 'الأدلة المتحققة موضحة أدناه.',
                'evidence_ids' => array_column($evidence['items'] ?? [], 'evidence_id'),
            ]],
            'limitations' => $evidence['limitations'] ?? [],
        ];
    }
}
