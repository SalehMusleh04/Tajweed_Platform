<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AiKnowledgeController;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\AiAssistant\InteractionCoordinator;
use App\Services\AiKnowledge\DeterministicContextResolver;
use App\Services\AiKnowledge\DeterministicRetrievalService;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AiKnowledgeApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai_tajweed.api_enabled' => true, 'cache.default' => 'database']);
    }

    private function questionPayload(): array
    {
        return [
            'question' => 'What is the exact verse text?',
            'query_type' => 'verse',
            'surah_number' => 108,
            'ayah_number' => 1,
        ];
    }

    private function directGuestRequest(string $token, string $key, array $payload = []): Request
    {
        return Request::create(
            '/api/ai/knowledge/query',
            'POST',
            $payload === [] ? $this->questionPayload() : $payload,
            ['tajweed_guest' => $token],
            [],
            ['HTTP_IDEMPOTENCY_KEY' => $key],
        );
    }

    private function askGuest(Request $request)
    {
        return app(AiKnowledgeController::class)->show(
            $request,
            app(DeterministicRetrievalService::class),
            app(DeterministicContextResolver::class),
        );
    }

    private function readGuestQuota(string $token)
    {
        return app(AiKnowledgeController::class)->quotaStatus(
            Request::create('/api/ai/quota', 'GET', [], ['tajweed_guest' => $token]),
        );
    }

    public function test_guest_can_make_three_questions_then_is_blocked_even_after_a_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00:00', 'Asia/Amman'));
        $token = str_repeat('a', 64);
        $responses = [];
        for ($index = 0; $index < 4; $index++) {
            if ($index === 1) {
                Carbon::setTestNow(Carbon::parse('2026-12-26 10:00:00', 'Asia/Amman'));
            }
            $responses[] = $this->askGuest($this->directGuestRequest($token, 'guest-question-'.$index));
        }

        $this->assertSame([200, 200, 200, 429], array_map(fn ($response) => $response->getStatusCode(), $responses));
        $this->assertSame([2, 1, 0, 0], array_map(fn ($response) => $response->getData(true)['remaining_questions'], $responses));
        $this->assertSame('guest_limit_reached', $responses[3]->getData(true)['code']);
        $this->assertDatabaseHas('ai_usage', [
            'owner_key' => 'guest:'.hash('sha256', $token),
            'usage_date' => '1970-01-01',
            'message_count' => 3,
        ]);
        $status = $this->readGuestQuota($token);
        $this->assertSame(3, $status->getData(true)['questions_used']);
        $this->assertSame(0, $status->getData(true)['questions_remaining']);
        $this->assertFalse($status->getData(true)['can_ask_question']);
        $this->assertTrue($status->getData(true)['authentication_required']);
        Carbon::setTestNow();
    }

    public function test_idempotent_retry_returns_cached_result_without_consuming_another_question(): void
    {
        $token = str_repeat('b', 64);
        $first = $this->askGuest($this->directGuestRequest($token, 'stable-request-1'));
        $retry = $this->askGuest($this->directGuestRequest($token, 'stable-request-1'));

        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(200, $retry->getStatusCode());
        $this->assertSame('true', $retry->headers->get('Idempotency-Replayed'));
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_durable_usage_commit_failure_rolls_back_and_retry_can_succeed(): void
    {
        $token = str_repeat('f', 64);
        $failUsageCommit = true;
        app('db')->listen(function (QueryExecuted $query) use (&$failUsageCommit): void {
            $sql = strtolower($query->sql);
            if ($failUsageCommit && str_starts_with(ltrim($sql), 'update') && str_contains($sql, 'ai_usage')) {
                $failUsageCommit = false;
                throw new \RuntimeException('Simulated durable usage commit failure.');
            }
        });

        $coordinator = app(InteractionCoordinator::class);
        $request = ['question' => 'verified verse'];
        try {
            $coordinator->execute(null, hash('sha256', $token), 'durable-rollback-001', 'knowledge', $request, static fn (): array => ['body' => ['status' => 'answered'], 'charge' => true]);
            $this->fail('The injected durable usage failure should interrupt the transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated durable usage commit failure.', $exception->getMessage());
        }

        $this->assertSame(0, (int) (AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count') ?? 0));
        $retry = $coordinator->execute(null, hash('sha256', $token), 'durable-rollback-001', 'knowledge', $request, static fn (): array => ['body' => ['status' => 'answered'], 'charge' => true]);
        $this->assertSame('completed', $retry['status']);
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_reusing_idempotency_key_for_different_request_is_rejected(): void
    {
        $token = str_repeat('c', 64);
        $this->askGuest($this->directGuestRequest($token, 'stable-request-2'));
        $different = $this->questionPayload();
        $different['question'] = 'A different request';

        $conflict = $this->askGuest($this->directGuestRequest($token, 'stable-request-2', $different));
        $this->assertSame(409, $conflict->getStatusCode());
        $this->assertSame('idempotency_key_reused', $conflict->getData(true)['code']);
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_invalid_question_and_missing_idempotency_key_do_not_consume_quota(): void
    {
        $this->postJson('/api/ai/knowledge/query', ['question' => '   ', 'query_type' => 'verse'])
            ->assertUnprocessable();
        $this->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertUnprocessable()->assertJsonPath('code', 'idempotency_key_required');
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_guest_route_issues_an_httponly_identity_cookie(): void
    {
        $response = $this->withHeader('Idempotency-Key', 'guest-route-001')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())->assertOk();

        $cookie = $response->getCookie('tajweed_guest', false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame(64, strlen($cookie->getValue()));
        $this->assertSame('guest', $response->json('actor'));
    }

    public function test_quota_status_reports_all_required_guest_fields_without_consuming_a_question(): void
    {
        $response = $this->getJson('/api/ai/quota')->assertOk()
            ->assertJsonPath('feature_enabled', true)
            ->assertJsonPath('actor', 'guest')
            ->assertJsonPath('questions_used', 0)
            ->assertJsonPath('questions_remaining', 3)
            ->assertJsonPath('question_limit', 3)
            ->assertJsonPath('can_ask_question', true)
            ->assertJsonPath('authentication_required', false);
        $this->assertNotNull($response->getCookie('tajweed_guest', false));
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_quota_status_renews_a_valid_cookie_without_changing_guest_identity(): void
    {
        $token = str_repeat('e', 64);
        $response = $this->readGuestQuota($token);
        $cookie = collect($response->headers->getCookies())->first(fn ($item) => $item->getName() === 'tajweed_guest');

        $this->assertNotNull($cookie);
        $this->assertSame($token, $cookie->getValue());
        $this->assertGreaterThan(now()->addDays(29)->getTimestamp(), $cookie->getExpiresTime());
        $this->assertSame(0, $response->getData(true)['questions_used']);
    }

    public function test_guest_identities_have_independent_quotas(): void
    {
        $first = str_repeat('1', 64);
        $second = str_repeat('2', 64);
        $firstResponse = $this->askGuest($this->directGuestRequest($first, 'independent-guest-1'));
        $secondResponse = $this->askGuest($this->directGuestRequest($second, 'independent-guest-1'));

        $this->assertSame(2, $firstResponse->getData(true)['questions_remaining']);
        $this->assertSame(2, $secondResponse->getData(true)['questions_remaining']);
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $first))->value('message_count'));
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $second))->value('message_count'));
    }

    public function test_login_uses_student_usage_without_consuming_the_previous_guest_quota(): void
    {
        $token = str_repeat('3', 64);
        $guestResponse = $this->askGuest($this->directGuestRequest($token, 'transition-guest-01'));
        $student = User::factory()->create([
            'role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01',
        ]);

        $studentResponse = $this->actingAs($student, 'web')->withHeader('Idempotency-Key', 'transition-student-01')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())->assertOk();

        $this->assertSame(2, $guestResponse->getData(true)['questions_remaining']);
        $this->assertSame('student', $studentResponse->json('actor'));
        $this->assertSame(1, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
        $this->assertSame(1, AiUsage::where('owner_key', 'user:'.$student->id)->value('message_count'));
        $this->assertSame(2, $this->readGuestQuota($token)->getData(true)['questions_remaining']);
    }

    public function test_missing_or_expired_cookie_creates_a_new_guest_identity(): void
    {
        $oldToken = str_repeat('4', 64);
        AiUsage::create([
            'user_id' => null,
            'guest_token' => hash('sha256', $oldToken),
            'owner_key' => 'guest:'.hash('sha256', $oldToken),
            'usage_date' => '1970-01-01',
            'message_count' => 3,
        ]);

        $newIdentityStatus = $this->getJson('/api/ai/quota')->assertOk();
        $newCookie = $newIdentityStatus->getCookie('tajweed_guest', false);

        $this->assertNotNull($newCookie);
        $this->assertNotSame($oldToken, $newCookie->getValue());
        $this->assertSame(0, $newIdentityStatus->json('questions_used'));
        $this->assertSame(3, $newIdentityStatus->json('questions_remaining'));
        $this->assertSame(3, AiUsage::where('owner_key', 'guest:'.hash('sha256', $oldToken))->value('message_count'));
    }

    public function test_feature_flag_disables_query_and_quota_endpoints(): void
    {
        config(['ai_tajweed.api_enabled' => false]);

        $this->withHeader('Idempotency-Key', 'disabled-route-001')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertStatus(503)->assertJsonPath('code', 'assistant_disabled');
        $this->getJson('/api/ai/quota')->assertStatus(503)
            ->assertJsonPath('code', 'assistant_disabled');
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_knowledge_source_failure_releases_guest_reservation(): void
    {
        $snapshot = new KnowledgeSnapshot(['quran' => base_path('storage/app/ai-knowledge/missing-test-source.txt')]);
        app()->instance(DeterministicRetrievalService::class, new DeterministicRetrievalService($snapshot));
        $token = str_repeat('d', 64);

        $response = $this->askGuest($this->directGuestRequest($token, 'guest-unavailable-001'));

        $this->assertSame('knowledge_unavailable', $response->getData(true)['knowledge']['status']);
        $this->assertSame(3, $response->getData(true)['remaining_questions']);
        $this->assertSame(0, AiUsage::where('owner_key', 'guest:'.hash('sha256', $token))->value('message_count'));
    }

    public function test_student_is_not_subject_to_guest_limit_and_gets_future_voice_contract(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'Asia/Amman'));
        $student = User::factory()->create([
            'role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01',
        ]);
        AiUsage::query()->insert([
            'user_id' => $student->id,
            'guest_token' => null,
            'owner_key' => 'user:'.$student->id,
            'usage_date' => now('Asia/Amman')->toDateString(),
            'message_count' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($student, 'web')->withHeader('Idempotency-Key', 'student-request-001')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertOk()->assertJsonPath('actor', 'student')
            ->assertJsonPath('remaining_questions', null)
            ->assertJsonPath('response.audio', null)
            ->assertJsonPath('speech.transcript', null)
            ->assertJsonPath('speech.status', 'provider_not_configured');
        $this->assertDatabaseHas('ai_usage', ['owner_key' => 'user:'.$student->id, 'message_count' => 21]);
        $this->getJson('/api/ai/quota')->assertOk()
            ->assertJsonPath('actor', 'student')
            ->assertJsonPath('questions_used', 21)
            ->assertJsonPath('questions_remaining', null)
            ->assertJsonPath('question_limit', null)
            ->assertJsonPath('can_ask_question', true)
            ->assertJsonPath('authentication_required', false);
        Carbon::setTestNow();
    }

    public function test_non_student_and_inactive_student_are_rejected_without_usage(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01',
        ]);
        $this->actingAs($teacher, 'web')->withHeader('Idempotency-Key', 'teacher-request-01')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertForbidden()->assertJsonPath('code', 'student_account_required');

        $admin = User::factory()->create([
            'role' => 'admin', 'status' => 'active', 'date_of_birth' => '1990-01-01',
        ]);
        $this->actingAs($admin, 'web')->withHeader('Idempotency-Key', 'admin-request-001')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertForbidden()->assertJsonPath('code', 'student_account_required');

        $student = User::factory()->create([
            'role' => 'student', 'status' => 'suspended', 'date_of_birth' => '1990-01-01',
        ]);
        $this->actingAs($student, 'web')->withHeader('Idempotency-Key', 'student-request-002')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertForbidden()->assertJsonPath('code', 'student_account_inactive');

        $underage = User::factory()->create([
            'role' => 'student', 'status' => 'active',
            'date_of_birth' => now('Asia/Amman')->subYearsNoOverflow(10)->toDateString(),
        ]);
        $this->actingAs($underage, 'web')->withHeader('Idempotency-Key', 'young-student-01')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())
            ->assertForbidden()->assertJsonPath('code', 'student_account_inactive');
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_knowledge_api_returns_exact_source_text_and_does_not_generate_answer_or_audio(): void
    {
        $response = $this->withHeader('Idempotency-Key', 'guest-source-001')
            ->postJson('/api/ai/knowledge/query', $this->questionPayload())->assertOk();

        $this->assertSame('guest', $response->json('actor'));
        $this->assertSame('text_generation_not_configured', $response->json('response.status'));
        $this->assertNull($response->json('response.text'));
        $this->assertNull($response->json('response.audio'));
        $this->assertNull($response->json('speech.audio'));
        $this->assertSame('found', $response->json('knowledge.status'));
    }

    public function test_voice_input_contract_is_explicit_and_does_not_consume_quota(): void
    {
        $payload = $this->questionPayload();
        unset($payload['question']);
        $payload['input_mode'] = 'voice';

        $response = $this->withHeader('Idempotency-Key', 'voice-input-001')
            ->postJson('/api/ai/knowledge/query', $payload)
            ->assertStatus(501)->assertJsonPath('code', 'voice_input_not_configured')
            ->assertJsonPath('speech.transcript', null)
            ->assertJsonPath('speech.audio', null)
            ->assertJsonPath('speech.status', 'provider_not_configured');
        $this->assertDatabaseCount('ai_usage', 0);
    }
}
