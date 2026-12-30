<?php

namespace App\Services\AiAssistant;

use RuntimeException;

/** Reviewed name-to-number mapping. It never supplies Quran text or verse content. */
final class SurahNameMap
{
    private ?array $lookup = null;

    public function records(): array
    {
        $path = __DIR__.'/Data/surah-name-map-v1.json';
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($data['version'] ?? null) !== 'surah-name-map-v1' || count($data['records'] ?? []) !== 114) {
            throw new RuntimeException('Surah name map failed its version or 114-record check.');
        }

        return $data['records'];
    }

    public function coverage(): array
    {
        $records = $this->records();
        $numbers = array_map(static fn (array $record): int => (int) $record['number'], $records);
        sort($numbers);

        return ['valid' => $numbers === range(1, 114), 'count' => count($numbers), 'version' => 'surah-name-map-v1'];
    }

    /** Return all matching canonical records; collisions are intentionally surfaced. */
    public function resolve(string $name): array
    {
        $key = $this->normalizeName($name);
        if ($key === '') {
            return [];
        }

        return $this->lookup()[$key] ?? [];
    }

    public function normalizeName(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[\x{0640}\p{Mn}\p{Me}]/u', '', $value) ?? '';
        $value = strtr($value, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ة' => 'ه',
        ]);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';
    }

    private function lookup(): array
    {
        if ($this->lookup !== null) {
            return $this->lookup;
        }

        $lookup = [];
        foreach ($this->records() as $record) {
            foreach (array_merge([$record['arabic'], $record['english']], $record['aliases'] ?? []) as $alias) {
                $key = $this->normalizeName($alias);
                $lookup[$key][$record['number']] = ['number' => $record['number'], 'arabic' => $record['arabic'], 'english' => $record['english']];
            }
        }
        foreach ($lookup as &$matches) {
            $matches = array_values($matches);
        }
        unset($matches);

        return $this->lookup = $lookup;
    }
}
