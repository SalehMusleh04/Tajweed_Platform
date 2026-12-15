<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentProfileTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = ['Origin' => 'http://localhost:5173'];

    public function test_profile_updates_only_permitted_fields_and_keeps_age_restrictions(): void
    {
        $this->getJson('/api/account/profile')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'parent', 'status' => 'active']), 'web')
            ->getJson('/api/account/profile')->assertForbidden();
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2012-01-01']);
        $this->actingAs($student, 'web')->patchJson('/api/account/profile', [
            'first_name' => '  نور  ', 'last_name' => 'الخطيب', 'timezone' => 'Europe/London',
        ])->assertOk()->assertJsonPath('data.first_name', 'نور')->assertJsonPath('data.timezone', 'Europe/London')
            ->assertJsonMissingPath('data.password');
        $this->patchJson('/api/account/profile', ['first_name' => '  ', 'timezone' => 'invalid/zone'])
            ->assertUnprocessable()->assertJsonValidationErrors(['first_name', 'timezone']);
        $this->patchJson('/api/account/profile', ['role' => 'admin', 'status' => 'active', 'parent_id' => null,
            'date_of_birth' => '1990-01-01', 'email' => 'another@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'status', 'parent_id', 'date_of_birth', 'email']);
        $this->getJson('/api/account/me')->assertOk()->assertJsonPath('data.first_name', 'نور')->assertJsonPath('data.can_book', false);
        $this->getJson('/api/student/subscriptions')->assertForbidden();
    }

    public function test_avatar_validation_private_delivery_replacement_and_removal(): void
    {
        Storage::fake('local');
        $student = $this->student();
        $this->actingAs($student, 'web')->postJson('/api/account/profile-image', [
            'avatar' => UploadedFile::fake()->create('fake.svg', 1, 'image/svg+xml'),
        ])->assertUnprocessable();
        $this->postJson('/api/account/profile-image', ['avatar' => $this->photo()])->assertOk()
            ->assertJsonMissingPath('data.profile_image');
        $old = $student->fresh()->profile_image;
        Storage::disk('local')->assertExists($old);
        $this->getJson('/api/account/me')->assertOk()->assertJsonPath('data.avatar_url', $student->fresh()->studentAvatarUrl());
        $this->actingAs($this->student(), 'web')->get('/api/account/profile-image')->assertNotFound();
        $this->actingAs($student, 'web')->get('/api/account/profile-image')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/api/account/profile-image', ['avatar' => $this->photo()])->assertOk();
        $new = $student->fresh()->profile_image;
        $this->assertNotSame($old, $new);
        Storage::disk('local')->assertMissing($old);
        $this->deleteJson('/api/account/profile-image')->assertNoContent();
        Storage::disk('local')->assertMissing($new);
        $this->assertNull($student->fresh()->profile_image);
    }

    public function test_session_management_preserves_current_cookie_and_rejects_foreign_handles(): void
    {
        config(['sanctum.stateful' => ['localhost:5173'], 'session.driver' => 'database']);
        $student = $this->student();
        $foreign = $this->student();
        $cookieName = config('session.cookie');
        $login = function (User $user) use ($cookieName) {
            auth()->forgetGuards();
            $this->withUnencryptedCookie($cookieName, '')->withCredentials();
            return $this->postJson('/api/account/login', ['email' => $user->email, 'password' => 'password'], self::ORIGIN)
                ->assertOk()->getCookie($cookieName, false)->getValue();
        };
        $other = $login($student);
        $current = $login($student);
        $foreignId = str_repeat('x', 40);
        DB::table('sessions')->insert(['id' => $foreignId, 'user_id' => $foreign->id, 'payload' => '',
            'last_activity' => now()->timestamp]);
        $this->withUnencryptedCookie($cookieName, $current);
        app('session')->driver()->flush();
        auth()->forgetGuards();
        $response = $this->getJson('/api/account/sessions', self::ORIGIN)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.id')->assertJsonMissingPath('data.0.payload');
        $handle = collect($response->json('data'))->firstWhere('current', false)['handle'];
        $foreignHandle = hash_hmac('sha256', 'student-session:'.$foreignId, config('app.key'));
        $this->deleteJson('/api/account/sessions/'.$foreignHandle, ['current_password' => 'password'], self::ORIGIN)->assertNotFound();
        $this->deleteJson('/api/account/sessions/'.$handle, ['current_password' => 'wrong'], self::ORIGIN)->assertUnprocessable();
        $this->deleteJson('/api/account/sessions/'.$handle, ['current_password' => 'password'], self::ORIGIN)->assertNoContent();
        auth()->forgetGuards();
        app('session')->driver()->flush();
        $this->withUnencryptedCookie($cookieName, $other)->getJson('/api/account/me', self::ORIGIN)->assertUnauthorized();
        $login($student);
        auth()->forgetGuards();
        app('session')->driver()->flush();
        $this->withUnencryptedCookie($cookieName, $current)
            ->deleteJson('/api/account/sessions/others', ['current_password' => 'password'], self::ORIGIN)->assertNoContent();
        $this->getJson('/api/account/me', self::ORIGIN)->assertOk()->assertJsonPath('data.id', $student->id);
        $this->assertSame(1, DB::table('sessions')->where('user_id', $student->id)->count());
        $this->assertDatabaseHas('sessions', ['id' => $foreignId, 'user_id' => $foreign->id]);
    }

    public function test_failed_avatar_storage_preserves_existing_avatar(): void
    {
        $student = $this->student();
        $old = 'student-avatars/'.$student->id.'/existing.png';
        $student->forceFill(['profile_image' => $old])->save();
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldNotReceive('delete');
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $this->actingAs($student, 'web')->postJson('/api/account/profile-image', ['avatar' => $this->photo()])
            ->assertServiceUnavailable();
        $this->assertSame($old, $student->fresh()->profile_image);
    }

    private function student(): User
    {
        return User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1997-01-01']);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('profile.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aDnsAAAAASUVORK5CYII='));
    }
}
