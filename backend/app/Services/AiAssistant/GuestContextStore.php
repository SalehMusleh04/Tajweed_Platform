<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Facades\Cache;

final class GuestContextStore
{
    public function get(string $guestHash): ?array
    {
        $state = Cache::store('database')->get($this->key($guestHash));

        return is_array($state) ? $state : null;
    }

    public function put(string $guestHash, array $state): void
    {
        Cache::store('database')->put(
            $this->key($guestHash),
            $state,
            now()->addMinutes((int) config('ai_assistant.guest_context_ttl_minutes', 30)),
        );
    }

    public function forget(string $guestHash): void
    {
        Cache::store('database')->forget($this->key($guestHash));
    }

    private function key(string $guestHash): string
    {
        return 'ai:guest-context:'.hash('sha256', $guestHash);
    }
}
