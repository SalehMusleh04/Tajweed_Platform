<?php

namespace App\Http\Controllers\Api;

use App\Models\AiInteractionReservation;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\AiAssistant\InteractionCoordinator;
use App\Services\AiAssistant\StudentAssistantEligibility;
use App\Services\AiKnowledge\DeterministicContextResolver;
use App\Services\AiKnowledge\DeterministicRetrievalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

final class AiKnowledgeController
{
    private const GUEST_LIMIT = 3;

    private const GUEST_USAGE_DATE = '1970-01-01';

    private const COOKIE_NAME = 'tajweed_guest';

    public function show(
        Request $request,
        DeterministicRetrievalService $retrieval,
        DeterministicContextResolver $resolver,
        ?StudentAssistantEligibility $eligibility = null,
        ?InteractionCoordinator $coordinator = null,
    ): JsonResponse {
        if (! config('ai_tajweed.api_enabled')) {
            return response()->json(['code' => 'assistant_disabled'], 503);
        }
        $data = $this->validateQuestion($request);
        $user = $request->user();
        if (($authorization = $this->authorizationError($user, $eligibility ?? app(StudentAssistantEligibility::class))) !== null) {
            return $authorization;
        }
        $idempotencyKey = $request->header('Idempotency-Key');
        if (! is_string($idempotencyKey) || ! preg_match('/\A[A-Za-z0-9._:-]{8,128}\z/', $idempotencyKey)) {
            return response()->json(['code' => 'idempotency_key_required'], 422);
        }
        if (($data['input_mode'] ?? 'text') === 'voice') {
            return response()->json([
                'code' => 'voice_input_not_configured',
                'input_mode' => 'voice',
                'speech' => ['transcript' => null, 'audio' => null, 'status' => 'provider_not_configured'],
                'question_limit' => $user === null ? self::GUEST_LIMIT : null,
                'can_ask_question' => false,
            ], 501);
        }

        $guestToken = $user === null ? $this->guestToken($request) : null;
        $guestHash = $guestToken === null ? null : hash('sha256', $guestToken);
        $result = ($coordinator ?? app(InteractionCoordinator::class))->execute(
            $user,
            $guestHash,
            $idempotencyKey,
            'knowledge',
            $data,
            function () use ($data, $retrieval, $resolver): array {
                $knowledge = match ($data['query_type']) {
                    'verse' => $retrieval->verse($data['surah_number'], $data['ayah_number']),
                    'verse_range' => $retrieval->verseRange($data['surah_number'], $data['start_ayah'], $data['end_ayah']),
                    'candidate' => $resolver->resolveCandidate($data['candidate_id'], $data['context'] ?? []),
                    default => $resolver->resolveVerse($data['surah_number'], $data['ayah_number'], $data['context'] ?? []),
                };
                $status = $knowledge['status'] ?? $knowledge['resolution_status'] ?? null;
                $charge = in_array($status, ['found', 'outside_pilot'], true)
                    || in_array($knowledge['resolution_status'] ?? null, ['applicable', 'approved_alternative', 'not_applicable'], true)
                    || count(array_filter($knowledge['results'] ?? [], static fn (array $item): bool => in_array($item['resolution_status'] ?? null, ['applicable', 'approved_alternative', 'not_applicable'], true))) > 0;
                $body = [
                    'knowledge' => $knowledge,
                    'response' => ['text' => null, 'audio' => null, 'status' => 'text_generation_not_configured'],
                    'speech' => ['input_mode' => $data['input_mode'] ?? 'text', 'transcript' => null, 'audio' => null, 'status' => 'provider_not_configured'],
                ];

                return ['body' => $body, 'charge' => $charge];
            },
        );

        if ($result['status'] === 'storage_unavailable') {
            $response = response()->json(['code' => 'interaction_storage_unavailable'], 503);
        } elseif ($result['status'] === 'conflict') {
            $response = response()->json(['code' => 'idempotency_key_reused'], 409);
        } elseif ($result['status'] === 'in_progress') {
            $response = response()->json(['code' => 'request_in_progress'], 202);
        } elseif ($result['status'] === 'replay_unavailable') {
            $response = response()->json(['code' => 'idempotent_response_deleted'], 410);
        } elseif ($result['status'] === 'limited') {
            $response = response()->json(['code' => 'guest_limit_reached', 'questions_used' => 3, 'questions_remaining' => 0, 'question_limit' => 3, 'can_ask_question' => false, 'authentication_required' => true, 'remaining_questions' => 0, 'login_url' => '/login'], 429);
        } else {
            $response = response()->json($result['payload']);
            if ($result['status'] === 'replayed') {
                $response->headers->set('Idempotency-Replayed', 'true');
            }
        }

        return $this->withGuestCookie($response, $guestToken, $request);
    }

    public function quotaStatus(Request $request, ?StudentAssistantEligibility $eligibility = null): JsonResponse
    {
        $user = $request->user();
        if (($authorization = $this->authorizationError($user, $eligibility ?? app(StudentAssistantEligibility::class))) !== null) {
            return $authorization;
        }
        $guestToken = $user === null ? $this->guestToken($request) : null;
        $guestHash = $guestToken === null ? null : hash('sha256', $guestToken);
        $usage = $user === null
            ? AiUsage::query()->where('owner_key', 'guest:'.$guestHash)->where('usage_date', self::GUEST_USAGE_DATE)->first()
            : AiUsage::query()->where('owner_key', 'user:'.$user->id)->whereDate('usage_date', now(config('account_eligibility.timezone', 'Asia/Amman'))->toDateString())->first();
        $used = (int) ($usage?->message_count ?? 0);
        $knowledgeEnabled = (bool) config('ai_tajweed.api_enabled');
        $assistantEnabled = (bool) config('ai_assistant.enabled', false);
        $enabled = $knowledgeEnabled || $assistantEnabled;
        $reserved = Schema::hasTable('ai_interaction_reservations')
            ? AiInteractionReservation::query()->where('owner_key', $user === null ? 'guest:'.$guestHash : 'user:'.$user->id)
                ->where('usage_date', $user === null ? self::GUEST_USAGE_DATE : now(config('account_eligibility.timezone', 'Asia/Amman'))->toDateString())
                ->where('state', 'reserved')->where('lease_expires_at', '>', now())->count()
            : 0;
        $remaining = $user === null ? max(0, self::GUEST_LIMIT - $used - $reserved) : null;

        $response = response()->json([
            'feature_enabled' => $enabled,
            'knowledge_api_enabled' => $knowledgeEnabled,
            'assistant_enabled' => $assistantEnabled,
            'actor' => $user === null ? 'guest' : 'student',
            'questions_used' => $used,
            'questions_reserved' => $reserved,
            'questions_remaining' => $remaining,
            'question_limit' => $user === null ? self::GUEST_LIMIT : null,
            'can_ask_question' => $enabled && ($user !== null || $used + $reserved < self::GUEST_LIMIT),
            'authentication_required' => $user === null && $used >= self::GUEST_LIMIT,
            'voice_input_supported' => false,
            'voice_output_supported' => false,
        ]);

        return $this->withGuestCookie($response, $guestToken, $request);
    }

    private function validateQuestion(Request $request): array
    {
        $data = $request->validate([
            'input_mode' => ['sometimes', 'in:text,voice'],
            'question' => ['required_unless:input_mode,voice', 'string', 'max:2000'],
            'query_type' => ['required', 'in:verse,verse_range,verse_rules,candidate'],
            'surah_number' => ['required_unless:query_type,candidate', 'integer', 'between:1,114'],
            'ayah_number' => ['required_if:query_type,verse,verse_rules', 'integer', 'min:1'],
            'start_ayah' => ['required_if:query_type,verse_range', 'integer', 'min:1'],
            'end_ayah' => ['required_if:query_type,verse_range', 'integer', 'gte:start_ayah'],
            'candidate_id' => ['required_if:query_type,candidate', 'string', 'max:160'],
            'context' => ['sometimes', 'array', 'max:4'],
            'context.word_boundaries' => ['sometimes', 'array', 'max:32'],
            'context.cross_ayah_boundaries' => ['sometimes', 'array', 'max:2'],
            'context.stops' => ['sometimes', 'array', 'max:32'],
            'context.profile' => ['sometimes', 'array', 'max:4'],
        ]);
        if (($data['query_type'] ?? null) === 'verse_range' && $data['end_ayah'] - $data['start_ayah'] + 1 > 20) {
            throw ValidationException::withMessages(['end_ayah' => ['The range may contain at most 20 ayahs.']]);
        }

        return $data;
    }

    private function guestToken(Request $request): string
    {
        $generated = $request->attributes->get('tajweed_guest_token');
        if (is_string($generated) && preg_match('/\A[a-f0-9]{64}\z/', $generated)) {
            return $generated;
        }
        $existing = $request->cookie(self::COOKIE_NAME);

        return is_string($existing) && preg_match('/\A[a-f0-9]{64}\z/', $existing) ? $existing : bin2hex(random_bytes(32));
    }

    private function authorizationError(?User $user, StudentAssistantEligibility $eligibility): ?JsonResponse
    {
        if ($user === null) {
            return null;
        }
        if ($user->role !== 'student') {
            return response()->json(['code' => 'student_account_required'], 403);
        }
        if ($user->status !== 'active' || $user->trashed() || ! $user->hasIndependentCredentials() || $user->date_of_birth === null) {
            return response()->json(['code' => 'student_account_inactive'], 403);
        }
        if (! $eligibility->allows($user)) {
            return response()->json(['code' => 'student_account_inactive'], 403);
        }

        return null;
    }

    private function withGuestCookie(JsonResponse $response, ?string $guestToken, Request $request): JsonResponse
    {
        if ($guestToken !== null) {
            $response->headers->setCookie(new Cookie(self::COOKIE_NAME, $guestToken, now()->addDays(30), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return $response;
    }
}
