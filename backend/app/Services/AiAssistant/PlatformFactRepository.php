<?php

namespace App\Services\AiAssistant;

use RuntimeException;

final class PlatformFactRepository
{
    public function findFor(string $question, string $locale, string $role): array
    {
        $data = json_decode((string) file_get_contents(__DIR__.'/Data/platform-facts-v1.json'), true, 512, JSON_THROW_ON_ERROR);
        if (($data['version'] ?? null) !== 'platform-facts-v1') {
            throw new RuntimeException('Platform fact set version is invalid.');
        }
        $text = mb_strtolower($question, 'UTF-8');
        $matches = [];
        foreach ($data['facts'] as $fact) {
            if (! in_array($role, $fact['allowed_roles'], true)) {
                continue;
            }
            foreach ($fact['keywords'][$locale] ?? [] as $keyword) {
                if (mb_stripos($text, $keyword, 0, 'UTF-8') !== false) {
                    $matches[$fact['id']] = $fact;
                    break;
                }
            }
        }

        return array_values($matches);
    }
}
