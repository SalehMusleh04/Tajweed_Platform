<?php

namespace App\Services\AiAssistant\Contracts;

interface LanguageModelProvider
{
    /** @return array<string, mixed> Untrusted structured draft, validated separately. */
    public function draft(array $request, array $evidence): array;
}
