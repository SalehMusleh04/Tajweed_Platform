<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiInteractionReservation;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\AiAssistant\GuestContextStore;
use App\Services\AiAssistant\InteractionCoordinator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AiAssistantApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai_assistant.enabled' => true, 'ai_assistant.llm_enabled' => false, 'ai_tajweed.api_enabled' => true]);
    }

    private function ask(string $token, string $key, string $question = 'Show Surah 108:1'): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('tajweed_guest', $token)->withHeader('Idempotency-Key', $key)
            ->postJson('/api/ai/assistant/query', ['question' => $question, 'locale' => 'en']);
    }

    public function test_ai_routes_remain_unavailable_outside_local_and_testing_environments(): void
    {
        config(['app.env' => 'production', 'ai_assistant.enabled' => true, 'ai_tajweed.api_enabled' => true]);

        $this->getJson('/api/ai/quota')->assertStatus(503)->assertJsonPath('code', 'assistant_disabled');
        $this->postJson('/api/ai/knowledge/query', ['question' => 'synthetic test'])->assertStatus(503)->assertJsonPath('code', 'assistant_disabled');
        $this->postJson('/api/ai/assistant/query', ['question' => 'synthetic test'])->assertStatus(503)->assertJsonPath('code', 'assistant_disabled');
        $this->getJson('/api/ai/conversations')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'student']))
            ->getJson('/api/ai/conversations')->assertStatus(503)->assertJsonPath('code', 'assistant_disabled');
    }

    public function test_assistant_answers_with_exact_backend_rendered_verse_and_replays_without_second_charge(): void
    {
        $token = str_repeat('a', 64);
        $first = $this->ask($token, 'assistant-read-001')->assertOk()->assertJsonPath('status', 'answered')->assertJsonPath('actor', 'guest');
        $verifiedVerse = $first->json('claims.0.text');
        $this->assertNotEmpty($verifiedVerse);
        $this->assertStringContainsString($verifiedVerse, $first->json('answer'));
        $replay = $this->ask($token, 'assistant-read-001')->assertOk()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame($first->json('answer'), $replay->json('answer'));
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_jordanian_arabic_general_question_uses_catalog_without_verse_reference(): void
    {
        $token = str_repeat('a', 64);
        $response = $this->ask($token, 'general-ikhfa-0001', 'شو حكم الإخفاء؟')->assertOk();

        $response->assertJsonPath('status', 'answered')->assertJsonPath('locale', 'ar');
        $this->assertSame('rule_catalog', $response->json('claims.0.type'));
        $this->assertStringNotContainsString('الكتالوج', $response->json('answer'));
        $this->assertLessThan(180, mb_strlen($response->json('answer'), 'UTF-8'));
        $this->assertStringNotContainsString('rule_id', $response->json('answer'));
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_natural_word_pair_and_guest_follow_up_reuse_context_without_asking_for_numeric_reference(): void
    {
        $token = str_repeat('b', 64);
        $first = $this->ask($token, 'natural-pair-0001', 'ما حكم النون قبل الشين في مِن شَرِّ؟')->assertOk();

        $first->assertJsonPath('status', 'answered')->assertJsonPath('locale', 'ar');
        $this->assertStringContainsString('عند الوصل', $first->json('answer'));
        $this->assertStringContainsString('عند الوقف', $first->json('answer'));
        $this->assertLessThan(180, mb_strlen($first->json('answer'), 'UTF-8'));
        $this->assertStringNotContainsString('Pilot', $first->json('answer'));
        $this->assertSame('conditional_rule', $first->json('claims.0.type'));

        $followUp = $this->ask($token, 'natural-pair-0002', 'وإذا وقفت على مِن؟')->assertOk();
        $followUp->assertJsonPath('status', 'answered')->assertJsonPath('locale', 'ar');
        $this->assertStringContainsString('لا يجري حكم بين الكلمتين', $followUp->json('answer'));
        $this->assertStringNotContainsString('حدّد السورة والآية', $followUp->json('answer'));
        $this->assertSame(2, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_guest_limit_is_shared_across_knowledge_and_assistant_apis(): void
    {
        $token = str_repeat('b', 64);
        $knowledge = ['question' => 'Exact verse', 'query_type' => 'verse', 'surah_number' => 108, 'ayah_number' => 1];
        $this->withCredentials()->withUnencryptedCookie('tajweed_guest', $token)->withHeader('Idempotency-Key', 'cross-route-001')->postJson('/api/ai/knowledge/query', $knowledge)->assertOk();
        $this->withCredentials()->withUnencryptedCookie('tajweed_guest', $token)->withHeader('Idempotency-Key', 'cross-route-002')->postJson('/api/ai/knowledge/query', $knowledge)->assertOk();
        $this->ask($token, 'cross-route-003')->assertOk();
        $this->ask($token, 'cross-route-004')->assertStatus(429)->assertJsonPath('code', 'guest_limit_reached');
        $this->assertSame(3, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_distinct_guest_identities_do_not_share_quota_or_idempotency(): void
    {
        $this->ask(str_repeat('c', 64), 'independent-key-01')->assertOk();
        $this->ask(str_repeat('d', 64), 'independent-key-01')->assertOk();
        $this->assertDatabaseCount('ai_usage', 2);
    }

    public function test_failure_releases_reservation_and_retry_can_charge_once(): void
    {
        $token = str_repeat('e', 64);
        $coordinator = app(InteractionCoordinator::class);
        try {
            $coordinator->execute(null, hash('sha256', $token), 'recoverable-key-01', 'assistant', ['question' => 'x'], static function (): array {
                throw new \RuntimeException('mock provider failed');
            });
            $this->fail('Expected the simulated provider failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('mock provider failed', $exception->getMessage());
        }
        $this->assertSame(0, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
        $retry = $coordinator->execute(null, hash('sha256', $token), 'recoverable-key-01', 'assistant', ['question' => 'x'], static fn (): array => ['body' => ['status' => 'answered'], 'charge' => true]);
        $this->assertSame('completed', $retry['status']);
        $this->assertSame(1, $retry['payload']['questions_used']);
    }

    public function test_expired_reservation_is_reassigned_and_stale_worker_cannot_commit(): void
    {
        config(['ai_assistant.reservation_lease_seconds' => 1]);
        $token = str_repeat('f', 64);
        $hash = hash('sha256', $token);
        $coordinator = app(InteractionCoordinator::class);
        $first = $coordinator->execute(null, $hash, 'expired-worker-001', 'assistant', ['question' => 'x'], static function (): array {
            return ['body' => [], 'charge' => false];
        });
        $reservation = AiInteractionReservation::query()->first();
        $reservation->forceFill(['state' => 'reserved', 'lease_token' => str_repeat('a', 64), 'lease_expires_at' => now()->subSecond(), 'response_payload' => null])->save();
        $retry = $coordinator->execute(null, $hash, 'expired-worker-001', 'assistant', ['question' => 'x'], static fn (): array => ['body' => ['status' => 'answered'], 'charge' => true]);
        $this->assertSame('completed', $retry['status']);
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.$hash)->value('message_count'));
    }

    public function test_expired_same_key_retry_cannot_bypass_a_full_guest_quota(): void
    {
        $token = str_repeat('e', 64);
        $hash = hash('sha256', $token);
        $coordinator = app(InteractionCoordinator::class);
        $coordinator->execute(null, $hash, 'expired-full-quota-001', 'assistant', ['question' => 'x'], static fn (): array => [
            'body' => ['status' => 'clarification_needed'], 'charge' => false,
        ]);
        AiUsage::query()->where('owner_key', 'guest:'.$hash)->update(['message_count' => 3]);
        AiInteractionReservation::query()->where('owner_key', 'guest:'.$hash)->update([
            'state' => 'reserved', 'lease_token' => str_repeat('b', 64),
            'lease_expires_at' => now()->subSecond(), 'response_payload' => null,
        ]);

        $ran = false;
        $retry = $coordinator->execute(null, $hash, 'expired-full-quota-001', 'assistant', ['question' => 'x'], static function () use (&$ran): array {
            $ran = true;

            return ['body' => ['status' => 'answered'], 'charge' => true];
        });

        $this->assertSame('limited', $retry['status']);
        $this->assertFalse($ran);
        $this->assertSame(3, AiUsage::where('owner_key', 'guest:'.$hash)->value('message_count'));
    }

    public function test_committed_replay_expires_after_24_hours_without_recharging(): void
    {
        $token = str_repeat('9', 64);
        $hash = hash('sha256', $token);
        $this->ask($token, 'replay-expiry-0001')->assertOk();
        $reservation = AiInteractionReservation::query()->where('owner_key', 'guest:'.$hash)->firstOrFail();
        DB::table('ai_interaction_reservations')->where('id', $reservation->id)
            ->update(['updated_at' => now()->subMinutes(1440)->subSecond()]);

        $this->ask($token, 'replay-expiry-0001')->assertStatus(410)->assertJsonPath('code', 'idempotent_response_deleted');

        $reservation->refresh();
        $this->assertSame('committed', $reservation->state);
        $this->assertNull($reservation->response_payload);
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.$hash)->value('message_count'));
    }

    public function test_scheduled_cleanup_expires_dormant_guest_payloads_without_deleting_quota_or_student_history(): void
    {
        $old = now()->subHours(25);
        $oldText = $old->toDateTimeString();
        $insertReservation = static function (string $owner, string $key, string $state, mixed $payload, ?Carbon $lease = null, ?int $userId = null, ?int $conversationId = null) use ($oldText): int {
            return (int) DB::table('ai_interaction_reservations')->insertGetId([
                'owner_key' => $owner,
                'usage_date' => '1970-01-01',
                'idempotency_key_hash' => hash('sha256', $key),
                'request_hash' => hash('sha256', 'request:'.$key),
                'state' => $state,
                'lease_token' => $lease === null ? null : str_repeat('a', 64),
                'lease_expires_at' => $lease,
                'response_payload' => $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR),
                'user_id' => $userId,
                'conversation_id' => $conversationId,
                'guest_token' => str_starts_with($owner, 'guest:') ? substr($owner, 6) : null,
                'created_at' => $oldText,
                'updated_at' => $oldText,
            ]);
        };

        $guestHash = hash('sha256', str_repeat('8', 64));
        $guestOwner = 'guest:'.$guestHash;
        DB::table('ai_usage')->insert([
            'guest_token' => $guestHash, 'owner_key' => $guestOwner, 'usage_date' => '1970-01-01',
            'message_count' => 2, 'created_at' => $oldText, 'updated_at' => $oldText,
        ]);
        $committedId = $insertReservation($guestOwner, 'dormant-committed-0001', 'committed', ['answer' => 'old response']);
        $completedId = $insertReservation($guestOwner, 'dormant-completed-0001', 'completed', ['answer' => 'old clarification']);
        $releasedId = $insertReservation($guestOwner, 'dormant-released-0001', 'released', null);
        $activeId = $insertReservation($guestOwner, 'still-active-0001', 'reserved', null, now()->addMinute());
        $expiredId = $insertReservation($guestOwner, 'expired-lease-0001', 'reserved', null, now()->subSecond());

        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now('Asia/Amman')->subYearsNoOverflow(20)->toDateString()]);
        $conversation = AiConversation::query()->create(['user_id' => $student->id, 'locale' => 'en']);
        $message = $conversation->messages()->create(['role' => 'user', 'body' => 'keep this history', 'kind' => 'assistant_question']);
        $studentOwner = 'user:'.$student->id;
        $insertReservation($studentOwner, 'student-committed-0001', 'committed', ['answer' => 'old response'], null, $student->id, $conversation->id);

        $this->assertSame(0, Artisan::call('ai:reservations:recover'));

        $committed = AiInteractionReservation::query()->findOrFail($committedId);
        $this->assertSame('committed', $committed->state);
        $this->assertNull($committed->response_payload);
        $this->assertSame(2, (int) DB::table('ai_usage')->where('owner_key', $guestOwner)->value('message_count'));
        $this->assertDatabaseMissing('ai_interaction_reservations', ['id' => $completedId]);
        $this->assertDatabaseMissing('ai_interaction_reservations', ['id' => $releasedId]);
        $this->assertDatabaseHas('ai_interaction_reservations', ['id' => $activeId, 'state' => 'reserved']);
        $this->assertDatabaseHas('ai_interaction_reservations', ['id' => $expiredId, 'state' => 'released']);
        $this->assertDatabaseHas('ai_conversations', ['id' => $conversation->id, 'user_id' => $student->id]);
        $this->assertDatabaseHas('ai_messages', ['id' => $message->id, 'body' => 'keep this history']);
        $this->assertDatabaseHas('ai_interaction_reservations', ['user_id' => $student->id, 'conversation_id' => $conversation->id, 'response_payload' => null]);
    }

    public function test_malformed_or_unsupported_requests_do_not_consume_guest_quota(): void
    {
        $token = str_repeat('1', 64);
        $this->withCredentials()->withUnencryptedCookie('tajweed_guest', $token)->withHeader('Idempotency-Key', 'blank-question-001')
            ->postJson('/api/ai/assistant/query', ['question' => '   '])->assertStatus(422);
        $this->ask($token, 'unsupported-query-01', 'Write a poem about Mars')->assertOk()->assertJsonPath('status', 'clarification_needed');
        $this->assertSame(0, (int) (AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count') ?? 0));
    }

    public function test_authenticated_ineligible_student_is_not_downgraded_to_guest(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now('Asia/Amman')->subYearsNoOverflow(11)->toDateString()]);
        $this->actingAs($student, 'web')->withHeader('Idempotency-Key', 'underage-ai-001')
            ->postJson('/api/ai/assistant/query', ['question' => 'Show Surah 108:1'])->assertForbidden()->assertJsonPath('code', 'student_account_inactive');
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_assistant_feature_gate_and_role_authorization_fail_closed(): void
    {
        $this->getJson('/api/ai/conversations')->assertUnauthorized();
        config(['ai_assistant.enabled' => false]);
        $this->ask(str_repeat('8', 64), 'assistant-disabled-01')->assertStatus(503)->assertJsonPath('code', 'assistant_disabled');
        config(['ai_assistant.enabled' => true]);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'date_of_birth' => now('Asia/Amman')->subYearsNoOverflow(20)->toDateString()]);
        $this->actingAs($teacher, 'web')->withHeader('Idempotency-Key', 'assistant-teacher-01')
            ->postJson('/api/ai/assistant/query', ['question' => 'Show Surah 108:1'])->assertForbidden()->assertJsonPath('code', 'student_account_required');
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_student_conversations_are_owned_continuable_deletable_and_do_not_restore_quota(): void
    {
        $owner = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now('Asia/Amman')->subYearsNoOverflow(20)->toDateString()]);
        $other = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now('Asia/Amman')->subYearsNoOverflow(20)->toDateString()]);

        $created = $this->actingAs($owner, 'web')->postJson('/api/ai/conversations', ['locale' => 'en'])->assertCreated();
        $conversationId = $created->json('data.id');
        $first = $this->actingAs($owner, 'web')->withHeader('Idempotency-Key', 'student-conversation-01')
            ->postJson('/api/ai/assistant/query', ['question' => 'Show Surah 108:1', 'locale' => 'en', 'conversation_id' => $conversationId])
            ->assertOk()->assertJsonPath('conversation_id', $conversationId);

        $this->actingAs($owner, 'web')->getJson('/api/ai/conversations')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($owner, 'web')->getJson('/api/ai/conversations/'.$conversationId)
            ->assertOk()->assertJsonCount(2, 'data.messages');
        $this->actingAs($other, 'web')->getJson('/api/ai/conversations/'.$conversationId)->assertNotFound();
        $this->actingAs($other, 'web')->deleteJson('/api/ai/conversations/'.$conversationId)->assertNotFound();

        $this->actingAs($owner, 'web')->deleteJson('/api/ai/conversations/'.$conversationId)->assertOk()->assertJsonPath('deleted', true);
        $this->assertSame(1, AiUsage::where('owner_key', 'user:'.$owner->id)->sum('message_count'));
        $reservation = AiInteractionReservation::query()->where('user_id', $owner->id)->firstOrFail();
        $this->assertNull($reservation->response_payload);
        $this->assertNull($reservation->conversation_id);

        $next = $this->actingAs($owner, 'web')->postJson('/api/ai/conversations', ['locale' => 'en'])->assertCreated()->json('data.id');
        $this->actingAs($owner, 'web')->withHeader('Idempotency-Key', 'student-conversation-02')
            ->postJson('/api/ai/assistant/query', ['question' => 'Show Surah 108:1', 'locale' => 'en', 'conversation_id' => $next])->assertOk();
        $this->actingAs($owner, 'web')->deleteJson('/api/ai/conversations')->assertOk()->assertJsonPath('conversation_count', 1);
        $this->assertSame(2, (int) AiUsage::where('owner_key', 'user:'.$owner->id)->sum('message_count'));
    }

    public function test_guest_context_expiry_does_not_change_completed_quota(): void
    {
        $token = str_repeat('7', 64);
        $this->ask($token, 'guest-context-exp-01')->assertOk();
        $guestHash = hash('sha256', $token);
        $context = app(GuestContextStore::class);
        $context->put($guestHash, ['canonical_reference' => ['surah_number' => 108, 'ayah_number' => 1]]);
        $this->assertNotNull($context->get($guestHash));

        Carbon::setTestNow(now()->addMinutes(31));
        try {
            $this->assertNull($context->get($guestHash));
            $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.$guestHash)->value('message_count'));
        } finally {
            Carbon::setTestNow();
        }
    }
}
