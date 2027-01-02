<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAiFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature = 'assistant'): Response
    {
        $enabled = match ($feature) {
            'knowledge' => (bool) config('ai_tajweed.api_enabled', false),
            'any' => (bool) config('ai_tajweed.api_enabled', false)
                || (bool) config('ai_assistant.enabled', false),
            default => (bool) config('ai_assistant.enabled', false),
        };

        if (! in_array((string) config('app.env'), ['local', 'testing'], true) || ! $enabled) {
            return response()->json(['code' => 'assistant_disabled'], 503);
        }

        return $next($request);
    }
}
