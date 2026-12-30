<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ReservationLeaseLost;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Services\AiAssistant\AssistantOrchestrator;
use App\Services\AiAssistant\GuestContextStore;
use App\Services\AiAssistant\InteractionCoordinator;
use App\Services\AiAssistant\StudentAssistantEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class AiAssistantController extends Controller
{
    private const COOKIE_NAME = 'tajweed_guest';

    public function query(
        Request $request,
        AssistantOrchestrator $orchestrator,
        InteractionCoordinator $coordinator,
        StudentAssistantEligibility $eligibility,
        GuestContextStore $guestContexts,
    ): JsonResponse {
        if (! config('ai_assistant.enabled', false)) {
            return response()->json(['code' => 'assistant_disabled'], 503);
        }
        $user = $request->user();
        if ($user !== null && $user->role !== 'student') {
            return response()->json(['code' => 'student_account_required'], 403);
        }
        if ($user !== null && ! $eligibility->allows($user)) {
            return response()->json(['code' => 'student_account_inactive'], 403);
        }
        $data = $request->validate([
            'question' => ['required', 'string', 'max:'.(int) config('ai_assistant.maximum_question_length', 2000)],
            'locale' => ['sometimes', 'in:ar,en'],
            'input_mode' => ['sometimes', 'in:text,voice'],
            'conversation_id' => ['sometimes', 'integer', 'min:1'],
            'verse_ref' => ['sometimes', 'array'],
            'verse_ref.surah_number' => ['required_with:verse_ref', 'integer', 'between:1,114'],
            'verse_ref.ayah_number' => ['required_with:verse_ref', 'integer', 'min:1'],
            'context' => ['sometimes', 'array', 'max:4'],
            'context.word_boundaries' => ['sometimes', 'array', 'max:32'],
            'context.cross_ayah_boundaries' => ['sometimes', 'array', 'max:2'],
            'context.stops' => ['sometimes', 'array', 'max:32'],
            'context.profile' => ['sometimes', 'array', 'max:4'],
        ]);
        $data['question'] = trim($data['question']);
        $data['locale'] = $data['locale'] ?? 'ar';
        $data['input_mode'] = $data['input_mode'] ?? 'text';
        if ($data['question'] === '') {
            return response()->json(['code' => 'question_required'], 422);
        }
        if ($data['input_mode'] === 'voice') {
            return response()->json(['code' => 'voice_input_not_configured', 'input_mode' => 'voice'], 501);
        }
        $idempotencyKey = $request->header('Idempotency-Key');
        if (! is_string($idempotencyKey) || ! preg_match('/\A[A-Za-z0-9._:-]{8,128}\z/', $idempotencyKey)) {
            return response()->json(['code' => 'idempotency_key_required'], 422);
        }

        $guestToken = null;
        $guestHash = null;
        if ($user === null) {
            $existing = $request->cookie(self::COOKIE_NAME);
            $guestToken = is_string($existing) && preg_match('/\A[a-f0-9]{64}\z/', $existing) ? $existing : bin2hex(random_bytes(32));
            $guestHash = hash('sha256', $guestToken);
        }

        $conversation = null;
        if ($user !== null && isset($data['conversation_id'])) {
            $conversation = AiConversation::query()->where('id', $data['conversation_id'])->where('user_id', $user->id)->first();
            if ($conversation === null) {
                return response()->json(['code' => 'conversation_not_found'], 404);
            }
        }
        $priorState = $conversation?->context_state ?? ($guestHash === null ? [] : ($guestContexts->get($guestHash) ?? []));
        $operationRequest = $data;
        unset($operationRequest['conversation_id']);
        $operationRequest['conversation_id'] = $conversation?->id ?? ($data['conversation_id'] ?? null);

        try {
            $result = $coordinator->execute($user, $guestHash, $idempotencyKey, 'assistant', $operationRequest, function () use ($orchestrator, $data, $user, $conversation, $priorState, $guestContexts, $guestHash): array {
                $result = $orchestrator->answer($data['question'], $data['locale'], $user === null ? 'guest' : 'student', $data, $priorState);
                $body = $result['body'];
                if ($user === null && $guestHash !== null && is_array($result['context_state'] ?? null) && $result['context_state'] !== []) {
                    $guestContexts->put($guestHash, $result['context_state']);
                }
                $persist = null;
                if ($user !== null) {
                    $persist = function (array $body) use ($user, $conversation, $data, $result): array {
                        $record = $conversation ?? new AiConversation(['user_id' => $user->id]);
                        $record->locale = $body['locale'] ?? $data['locale'];
                        if (is_array($result['context_state'] ?? null) && $result['context_state'] !== []) {
                            $record->context_state = $result['context_state'];
                        }
                        $record->expires_at = null;
                        $record->save();
                        $record->messages()->create(['role' => 'user', 'body' => $data['question'], 'kind' => 'assistant_question', 'provider' => null]);
                        $record->messages()->create(['role' => 'assistant', 'body' => $body['answer'], 'kind' => 'assistant_answer', 'provider' => 'deterministic']);
                        $body['conversation_id'] = $record->id;

                        return $body;
                    };
                }

                return ['body' => $body, 'charge' => $result['charge'], 'persist' => $persist];
            });
        } catch (ReservationLeaseLost) {
            return $this->withGuestCookie(response()->json(['code' => 'reservation_expired_retry'], 409), $guestToken, $request);
        }

        if ($result['status'] === 'storage_unavailable') {
            $response = response()->json(['code' => 'interaction_storage_unavailable'], 503);
        } elseif ($result['status'] === 'conflict') {
            $response = response()->json(['code' => 'idempotency_key_reused'], 409);
        } elseif ($result['status'] === 'in_progress') {
            $response = response()->json(['code' => 'request_in_progress'], 202);
        } elseif ($result['status'] === 'replay_unavailable') {
            $response = response()->json(['code' => 'idempotent_response_deleted'], 410);
        } elseif ($result['status'] === 'limited') {
            $response = response()->json(['code' => 'guest_limit_reached', 'message' => 'Please sign in to continue using the Tajweed assistant.', 'questions_used' => 3, 'questions_remaining' => 0, 'question_limit' => 3, 'can_ask_question' => false, 'authentication_required' => true, 'remaining_questions' => 0, 'login_url' => '/login'], 429);
        } else {
            $response = response()->json($result['payload']);
            if ($result['status'] === 'replayed') {
                $response->headers->set('Idempotency-Replayed', 'true');
            }
        }

        return $this->withGuestCookie($response, $guestToken, $request);
    }

    private function withGuestCookie(JsonResponse $response, ?string $guestToken, Request $request): JsonResponse
    {
        if ($guestToken !== null) {
            $response->headers->setCookie(new Cookie(self::COOKIE_NAME, $guestToken, now()->addDays(30), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return $response;
    }
}
