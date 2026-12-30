<?php

namespace App\Services\AiAssistant;

use App\Exceptions\ReservationLeaseLost;
use App\Models\AiInteractionReservation;
use App\Models\AiUsage;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Durable actor-scoped reservation, single-use commit, release and response replay. */
final class InteractionCoordinator
{
    public function execute(?User $user, ?string $guestHash, string $idempotencyKey, string $kind, array $request, Closure $work): array
    {
        if (! Schema::hasTable('ai_usage') || ! Schema::hasTable('ai_interaction_reservations')) {
            return ['status' => 'storage_unavailable'];
        }
        if (($user === null) === ($guestHash === null)) {
            throw new RuntimeException('Exactly one AI interaction actor is required.');
        }

        $ownerKey = $user === null ? 'guest:'.$guestHash : 'user:'.$user->id;
        $usageDate = $user === null ? '1970-01-01' : now(config('account_eligibility.timezone', 'Asia/Amman'))->toDateString();
        $requestHash = hash('sha256', json_encode($this->canonicalize(['kind' => $kind, 'request' => $request]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $keyHash = hash('sha256', $idempotencyKey);
        $reservation = $this->reserve($user, $guestHash, $ownerKey, $usageDate, $keyHash, $requestHash);
        if ($reservation['status'] !== 'reserved') {
            return $reservation;
        }

        try {
            $result = $work();
            if (! is_array($result) || ! is_array($result['body'] ?? null) || ! is_bool($result['charge'] ?? null)) {
                throw new RuntimeException('AI interaction returned an invalid internal result.');
            }
            $payload = $this->finalize($user, $ownerKey, $usageDate, $reservation['id'], $reservation['lease_token'], $result['body'], $result['charge'], $result['persist'] ?? null);

            return ['status' => 'completed', 'payload' => $payload, 'replayed' => false];
        } catch (\Throwable $exception) {
            $this->release($ownerKey, $usageDate, $reservation['id'], $reservation['lease_token']);
            throw $exception;
        }
    }

    private function reserve(?User $user, ?string $guestHash, string $ownerKey, string $usageDate, string $keyHash, string $requestHash): array
    {
        return $this->transactionWithLockRetry(fn (): array => DB::transaction(function () use ($user, $guestHash, $ownerKey, $usageDate, $keyHash, $requestHash): array {
            $now = now();
            $cutoff = $now->copy()->subMinutes((int) config('ai_assistant.idempotency_ttl_minutes', 1440));
            AiUsage::query()->insertOrIgnore([
                'user_id' => $user?->id,
                'guest_token' => $guestHash,
                'owner_key' => $ownerKey,
                'usage_date' => $usageDate,
                'message_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $usage = AiUsage::query()->where('owner_key', $ownerKey)->where('usage_date', $usageDate)->lockForUpdate()->first();
            if ($usage === null) {
                throw new RuntimeException('AI usage row could not be initialized.');
            }

            AiInteractionReservation::query()->where('owner_key', $ownerKey)->where('usage_date', $usageDate)
                ->where('state', 'reserved')->where('lease_expires_at', '<=', $now)
                ->update(['state' => 'released', 'lease_token' => null, 'lease_expires_at' => null, 'updated_at' => $now]);

            $existing = AiInteractionReservation::query()->where('owner_key', $ownerKey)->where('idempotency_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    return ['status' => 'conflict'];
                }
                if (in_array($existing->state, ['committed', 'completed'], true)
                    && is_array($existing->response_payload)
                    && ($existing->updated_at === null || $existing->updated_at->lte($cutoff))) {
                    DB::table('ai_interaction_reservations')->where('id', $existing->id)->update(['response_payload' => null]);

                    return ['status' => 'replay_unavailable'];
                }
                if (in_array($existing->state, ['committed', 'completed'], true) && is_array($existing->response_payload)) {
                    return ['status' => 'replayed', 'payload' => $existing->response_payload];
                }
                if (in_array($existing->state, ['committed', 'completed'], true)) {
                    return ['status' => 'replay_unavailable'];
                }
                if ($existing->state === 'reserved' && $existing->lease_expires_at?->isFuture()) {
                    return ['status' => 'in_progress'];
                }
                $active = AiInteractionReservation::query()->where('owner_key', $ownerKey)->where('usage_date', $usageDate)
                    ->where('state', 'reserved')->where('lease_expires_at', '>', $now)
                    ->where('id', '<>', $existing->id)->count();
                if ($user === null && (int) $usage->message_count + $active >= (int) config('ai_assistant.guest_limit', 3)) {
                    return ['status' => 'limited', 'used' => (int) $usage->message_count];
                }
                $lease = bin2hex(random_bytes(32));
                $existing->forceFill([
                    'state' => 'reserved', 'lease_token' => $lease,
                    'lease_expires_at' => $now->copy()->addSeconds((int) config('ai_assistant.reservation_lease_seconds', 120)),
                    'response_payload' => null,
                ])->save();
                $reservationId = $existing->id;
            } else {
                $active = AiInteractionReservation::query()->where('owner_key', $ownerKey)->where('usage_date', $usageDate)
                    ->where('state', 'reserved')->where('lease_expires_at', '>', $now)->count();
                if ($user === null && (int) $usage->message_count + $active >= (int) config('ai_assistant.guest_limit', 3)) {
                    return ['status' => 'limited', 'used' => (int) $usage->message_count];
                }
                $lease = bin2hex(random_bytes(32));
                $reservationId = AiInteractionReservation::query()->insertGetId([
                    'owner_key' => $ownerKey, 'usage_date' => $usageDate,
                    'idempotency_key_hash' => $keyHash, 'request_hash' => $requestHash,
                    'state' => 'reserved', 'lease_token' => $lease,
                    'lease_expires_at' => $now->copy()->addSeconds((int) config('ai_assistant.reservation_lease_seconds', 120)),
                    'user_id' => $user?->id, 'guest_token' => $guestHash,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            return ['status' => 'reserved', 'id' => $reservationId, 'lease_token' => $lease];
        }, 3));
    }

    private function finalize(?User $user, string $ownerKey, string $usageDate, int $reservationId, string $leaseToken, array $body, bool $charge, mixed $persist): array
    {
        return $this->transactionWithLockRetry(fn (): array => DB::transaction(function () use ($user, $ownerKey, $usageDate, $reservationId, $leaseToken, $body, $charge, $persist): array {
            $usage = AiUsage::query()->where('owner_key', $ownerKey)->where('usage_date', $usageDate)->lockForUpdate()->first();
            $reservation = AiInteractionReservation::query()->whereKey($reservationId)->where('owner_key', $ownerKey)->lockForUpdate()->first();
            if ($usage === null || $reservation === null || $reservation->state !== 'reserved'
                || ! is_string($reservation->lease_token) || ! hash_equals($reservation->lease_token, $leaseToken)
                || $reservation->lease_expires_at === null || ! $reservation->lease_expires_at->isFuture()) {
                throw new ReservationLeaseLost('The AI interaction reservation expired or was reassigned before completion.');
            }
            if ($persist instanceof Closure) {
                $body = $persist($body);
                if (! is_array($body)) {
                    throw new RuntimeException('AI interaction persistence callback returned an invalid payload.');
                }
            }
            if ($charge) {
                $usage->increment('message_count');
                $usage->refresh();
            }
            $guest = $user === null;
            $used = (int) $usage->message_count;
            $limit = $guest ? (int) config('ai_assistant.guest_limit', 3) : null;
            $payload = array_merge($body, [
                'actor' => $guest ? 'guest' : 'student',
                'questions_used' => $used,
                'questions_remaining' => $guest ? max(0, $limit - $used) : null,
                'remaining_questions' => $guest ? max(0, $limit - $used) : null,
                'question_limit' => $limit,
                'can_ask_question' => ! $guest || $used < $limit,
                'authentication_required' => $guest && $used >= $limit,
            ]);
            $reservation->forceFill([
                'state' => $charge ? 'committed' : 'completed',
                'conversation_id' => $body['conversation_id'] ?? null,
                'lease_token' => null,
                'lease_expires_at' => null,
                'response_payload' => $payload,
            ])->save();

            return $payload;
        }, 3));
    }

    private function release(string $ownerKey, string $usageDate, int $reservationId, string $leaseToken): void
    {
        $this->transactionWithLockRetry(fn () => DB::transaction(function () use ($ownerKey, $usageDate, $reservationId, $leaseToken): void {
            AiUsage::query()->where('owner_key', $ownerKey)->where('usage_date', $usageDate)->lockForUpdate()->first();
            $reservation = AiInteractionReservation::query()->whereKey($reservationId)->where('owner_key', $ownerKey)->lockForUpdate()->first();
            if ($reservation !== null && $reservation->state === 'reserved' && is_string($reservation->lease_token)
                && hash_equals($reservation->lease_token, $leaseToken)) {
                $reservation->forceFill(['state' => 'released', 'lease_token' => null, 'lease_expires_at' => null, 'response_payload' => null])->save();
            }
        }, 3));
    }

    private function transactionWithLockRetry(Closure $transaction): mixed
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                return $transaction();
            } catch (QueryException $exception) {
                $message = strtolower($exception->getMessage());
                $retryable = (string) $exception->getCode() === '40001'
                    || str_contains($message, 'deadlock found')
                    || str_contains($message, 'lock wait timeout');
                if (! $retryable || $attempt === 5) {
                    throw $exception;
                }
                usleep(random_int(10000, 40000) * ($attempt + 1));
            }
        }

        throw new RuntimeException('AI transaction retry budget was exhausted.');
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->canonicalize($item);
            }
        }
        unset($item);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
