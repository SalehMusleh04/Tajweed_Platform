<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPublicPassword;
use App\Notifications\VerifyPublicEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['Origin' => 'http://localhost:5173'];

    public function test_registration_and_signed_verification_preserve_existing_access_rules(): void
    {
        Notification::fake();
        $this->withSession([])->postJson('/api/account/register', [
            'role' => 'teacher', 'email' => 'new.teacher@example.test', 'first_name' => 'Test', 'last_name' => 'Teacher',
            'gender' => 'female', 'date_of_birth' => '1990-01-01', 'password' => 'test-pass-123',
            'password_confirmation' => 'test-pass-123',
        ], self::HEADERS)->assertCreated();
        $teacher = User::where('email', 'new.teacher@example.test')->firstOrFail();
        Notification::assertSentTo($teacher, VerifyPublicEmail::class);
        $this->assertFalse($teacher->hasVerifiedEmail());
        $link = Notification::sent($teacher, VerifyPublicEmail::class)->first()->toMail($teacher)->actionUrl;
        $this->get($link.'&tampered=1')->assertRedirectContains('result=invalid');
        $this->assertFalse($teacher->fresh()->hasVerifiedEmail());
        $this->get($link)->assertRedirectContains('result=verified');
        $this->assertTrue($teacher->fresh()->hasVerifiedEmail());
        $this->assertNull($teacher->teacherProfile);
        $this->actingAs($teacher->fresh(), 'web')->postJson('/api/account/email/resend', [], self::HEADERS)->assertNoContent();
        Notification::assertSentToTimes($teacher, VerifyPublicEmail::class, 1);

        $student = User::factory()->unverified()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2000-01-01']);
        $this->actingAs($student, 'web')->withSession(['password_hash_web' => null])
            ->postJson('/api/account/email/resend', [], self::HEADERS)->assertNoContent();
        Notification::assertSentTo($student, VerifyPublicEmail::class);
        $expired = URL::temporarySignedRoute('public.email.verify', now()->subMinute(), ['id' => $student->id, 'hash' => sha1($student->email)]);
        $this->get($expired)->assertRedirectContains('result=invalid');
        $this->assertFalse($student->fresh()->hasVerifiedEmail());
    }

    public function test_reset_responses_are_uniform_and_token_is_single_use(): void
    {
        Notification::fake();
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2000-01-01', 'email' => 'student@example.test']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'email' => 'admin@example.test']);
        $disabled = User::factory()->create(['role' => 'teacher', 'status' => 'suspended', 'email' => 'suspended@example.test']);
        foreach ([$student->email, $admin->email, $disabled->email, 'missing@example.test'] as $email) {
            $this->withSession([])->postJson('/api/account/forgot-password', ['email' => $email], self::HEADERS)->assertAccepted()->assertExactJson([]);
        }
        Notification::assertSentToTimes($student, ResetPublicPassword::class, 1);
        Notification::assertNotSentTo($admin, ResetPublicPassword::class);
        Notification::assertNotSentTo($disabled, ResetPublicPassword::class);
        $token = Notification::sent($student, ResetPublicPassword::class)->first()->token;
        $payload = ['email' => $student->email, 'token' => $token, 'password' => ' new password ', 'password_confirmation' => ' new password '];
        $this->postJson('/api/account/reset-password', array_replace($payload, ['token' => 'wrong']), self::HEADERS)->assertUnprocessable();
        $this->postJson('/api/account/reset-password', $payload, self::HEADERS)->assertNoContent();
        $this->assertTrue(Hash::check(' new password ', $student->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $student->email]);
        $this->postJson('/api/account/reset-password', $payload, self::HEADERS)->assertUnprocessable();
        $this->postJson('/api/account/login', ['email' => $student->email, 'password' => 'wrong'], self::HEADERS)->assertUnauthorized();
        $this->postJson('/api/account/login', ['email' => $student->email, 'password' => ' new password '], self::HEADERS)->assertOk();
        $this->postJson('/api/account/logout', [], self::HEADERS)->assertOk();
        $this->assertGuest('web');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_reset_revokes_database_sessions_and_enforces_expiry(): void
    {
        Notification::fake();
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'email' => 'teacher@example.test']);
        $this->withSession([])->postJson('/api/account/forgot-password', ['email' => $teacher->email], self::HEADERS)->assertAccepted();
        $token = Notification::sent($teacher, ResetPublicPassword::class)->first()->token;
        $payload = ['email' => $teacher->email, 'token' => $token, 'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123'];
        $this->travel(90)->minutes();
        $this->postJson('/api/account/reset-password', $payload, self::HEADERS)->assertUnprocessable();
        $this->postJson('/api/account/forgot-password', ['email' => $teacher->email], self::HEADERS)->assertAccepted();
        $payload['token'] = Notification::sent($teacher, ResetPublicPassword::class)->last()->token;
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'fixture-old', 'user_id' => $teacher->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->postJson('/api/account/reset-password', $payload, self::HEADERS)->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['id' => 'fixture-old']);
    }
}
