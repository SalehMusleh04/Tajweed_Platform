<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = ['Origin' => 'http://localhost:5173'];

    public static function roles(): array
    {
        return [['parent'], ['student']];
    }

    #[DataProvider('roles')]
    public function test_parent_and_student_keep_current_cookie_and_revoke_other_sessions(string $role): void
    {
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
        $user = User::factory()->create(['role' => $role, 'status' => 'active', 'date_of_birth' => now()->subYears(30)]);
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $cookieName = config('session.cookie');
        $this->withUnencryptedCookie($cookieName, '')->withCredentials();
        auth()->forgetGuards();
        $otherCookie = $this->postJson('/api/account/login', $credentials, self::ORIGIN)->assertOk()->getCookie($cookieName, false)->getValue();
        $this->withUnencryptedCookie($cookieName, '');
        auth()->forgetGuards();
        $currentCookie = $this->postJson('/api/account/login', $credentials, self::ORIGIN)->assertOk()->getCookie($cookieName, false)->getValue();
        $this->assertNotSame($currentCookie, $otherCookie);
        $this->assertSame(2, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->withUnencryptedCookie($cookieName, $currentCookie);
        auth()->forgetGuards();
        $next = 'NewTest'.Str::random(14);
        $payload = ['current_password' => 'wrong', 'password' => $next, 'password_confirmation' => $next];
        $this->patchJson('/api/account/password', $payload, self::ORIGIN)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $result = $this->patchJson('/api/account/password', [...$payload, 'current_password' => 'password'], self::ORIGIN)->assertNoContent();
        $changed = $result->getCookie($cookieName, false)->getValue();
        $this->assertNotSame($currentCookie, $changed);
        $this->assertTrue(Hash::check($next, $user->fresh()->password));
        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->withUnencryptedCookie($cookieName, $otherCookie);
        app('session')->driver()->flush();
        auth()->forgetGuards();
        $this->getJson('/api/account/me', self::ORIGIN)->assertUnauthorized();
        $this->withUnencryptedCookie($cookieName, $changed);
        app('session')->driver()->flush();
        auth()->forgetGuards();
        $this->getJson('/api/account/me', self::ORIGIN)->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_child_mode_cannot_change_the_parent_password(): void
    {
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
        $parent = User::factory()->create(['role' => 'parent', 'status' => 'active', 'verification_status' => 'approved']);
        $child = User::factory()->create(['role' => 'student', 'status' => 'active', 'parent_id' => $parent->id,
            'email' => null, 'password' => null, 'date_of_birth' => now()->subYears(8), 'child_access_version' => (string) Str::uuid()]);
        $this->actingAs($parent, 'web')->withSession(['managed_child' => ['id' => $child->id, 'version' => $child->child_access_version]]);
        $this->patchJson('/api/account/password', [], self::ORIGIN)->assertForbidden();
        $this->assertTrue(Hash::check('password', $parent->fresh()->password));
    }
}
