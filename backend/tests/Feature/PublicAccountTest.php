<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicAccountTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['Origin' => 'http://localhost:5173'];

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->travelTo(now('Asia/Amman')->setDate(2026, 12, 9)->startOfDay());
    }

    public function test_student_self_registration_starts_at_the_eleventh_birthday(): void
    {
        $payload = $this->payload('student@example.test', '2015-12-10');
        $this->postJson('/api/account/register', $payload)
            ->assertStatus(419);
        $this->postJson('/api/account/register', $payload, self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_required');
        $this->assertDatabaseMissing('users', ['email' => 'student@example.test']);

        $payload['date_of_birth'] = '2015-12-09';
        $this->postJson('/api/account/register', $payload, self::HEADERS)
            ->assertCreated()->assertJsonPath('data.role', 'student')->assertJsonPath('data.parent_id', null);

        $student = User::where('email', 'student@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Test-password-2026', $student->password));

        $this->postJson('/api/account/register', $payload, self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_public_registration_rejects_privileged_roles_and_invalid_fields(): void
    {
        $payload = $this->payload('invalid@example.test');
        $this->postJson('/api/account/register', [
            ...$payload, 'role' => 'admin', 'parent_id' => 7, 'status' => 'active',
            'gender' => null, 'password_confirmation' => 'different',
        ], self::HEADERS)->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'parent_id', 'status', 'gender', 'password']);

        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.test']);
    }

    public function test_shared_login_accepts_an_existing_active_admin(): void
    {
        $admin = User::factory()->create([
            'email' => 'Legacy-Admin@example.test',
            'role' => 'admin',
            'status' => 'active',
        ]);
        $suspended = User::factory()->create(['role' => 'admin', 'status' => 'suspended']);
        $this->postJson('/api/account/login', [
            'email' => $suspended->email, 'password' => 'password',
        ], self::HEADERS)->assertForbidden();

        $this->postJson('/api/account/login', [
            'email' => $admin->email, 'password' => 'password',
        ], self::HEADERS)->assertOk()->assertJsonPath('data.role', 'admin');
        $this->getJson('/api/account/me', self::HEADERS)
            ->assertOk()->assertJsonPath('data.id', $admin->id)->assertJsonPath('data.role', 'admin');
        $this->getJson('/api/admin/me', self::HEADERS)->assertOk()->assertJsonPath('id', $admin->id);
        $this->getJson('/api/account/children', self::HEADERS)->assertForbidden();
    }

    public function test_legacy_child_creation_is_blocked_and_existing_links_are_preserved(): void
    {
        $parent = User::factory()->create(['role' => 'parent', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'parent', 'status' => 'active']);
        $payload = $this->payload('child@example.test', '2016-12-09');
        unset($payload['role']);

        $this->postJson('/api/account/children', $payload, self::HEADERS)->assertUnauthorized();
        $this->actingAs($parent, 'web');
        $this->postJson('/api/account/children', $payload, self::HEADERS)->assertForbidden();
        $parent->forceFill(['email_verified_at' => now(), 'verification_status' => 'approved'])->save();
        $this->postJson('/api/account/children', $payload, self::HEADERS)->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
        $childId = User::factory()->create([
            'role' => 'student', 'status' => 'active', 'parent_id' => $parent->id,
            'email' => 'child@example.test', 'password' => 'Test-password-2026', 'date_of_birth' => '2016-12-09',
        ])->id;

        $this->getJson('/api/account/children', self::HEADERS)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other, 'web')->getJson('/api/account/children', self::HEADERS)
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/account/login', [
            'email' => 'child@example.test', 'password' => 'Test-password-2026',
        ], self::HEADERS)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $childId, 'email' => 'child@example.test', 'parent_id' => $parent->id]);
        $this->actingAs(User::factory()->create(['role' => 'student', 'status' => 'active']), 'web');
        $this->getJson('/api/account/children', self::HEADERS)->assertForbidden();
        $this->postJson('/api/account/children', $payload, self::HEADERS)->assertForbidden();
        $this->postJson('/api/account/qualifications', ['qualifications' => 'Fixture'], self::HEADERS)->assertForbidden();
        $this->getJson('/api/admin/dashboard', self::HEADERS)->assertForbidden();
    }

    public function test_teacher_only_enters_review_after_submitting_and_can_resubmit_after_rejection(): void
    {
        $teacherId = $this->postJson('/api/account/register', [
            ...$this->payload('teacher@example.test'), 'role' => 'teacher',
        ], self::HEADERS)->assertCreated()->json('data.id');
        $this->assertDatabaseMissing('teacher_profiles', ['user_id' => $teacherId]);

        $teacher = User::findOrFail($teacherId);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($teacher->refresh(), 'web')->getJson('/api/account/me', self::HEADERS)
            ->assertOk()->assertJsonPath('data.qualification_status', 'draft');

        $this->postJson('/api/account/qualifications', ['qualifications' => 'First submission'], self::HEADERS)
            ->assertOk()->assertJsonPath('data.qualification_status', 'pending');
        $this->postJson('/api/account/qualifications', ['qualifications' => 'Duplicate'], self::HEADERS)
            ->assertConflict();
        $profileId = $teacher->teacherProfile()->firstOrFail()->id;
        $this->flushSession();
        $this->actingAs($admin, 'web')->getJson('/api/admin/teachers?approval_status=pending', self::HEADERS)
            ->assertOk()->assertJsonPath('data.0.id', $profileId);
        $this->patchJson("/api/admin/teachers/{$profileId}/reject", ['rejection_reason' => 'Please add detail'], self::HEADERS)
            ->assertOk();
        $this->flushSession();
        $this->actingAs($teacher->refresh(), 'web')->getJson('/api/account/me', self::HEADERS)
            ->assertOk()->assertJsonPath('data.rejection_reason', 'Please add detail');
        $this->postJson('/api/account/qualifications', ['qualifications' => 'Updated submission'], self::HEADERS)
            ->assertConflict();
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->postJson('/api/teacher/profile/documents', [
            'kind' => 'identity',
            'documents' => [\Illuminate\Http\UploadedFile::fake()->create('new.pdf', 5, 'application/pdf')],
        ], self::HEADERS)->assertNoContent();
        $this->postJson('/api/teacher/profile/documents/submit', [], self::HEADERS)->assertNoContent();
        $this->flushSession();
        $this->actingAs($admin, 'web')->patchJson("/api/admin/teachers/{$profileId}/approve", [], self::HEADERS)
            ->assertOk()->assertJsonPath('data.approval_status', 'approved');
        $this->flushSession();
        $this->actingAs($teacher->refresh(), 'web')->getJson('/api/account/me', self::HEADERS)
            ->assertOk()->assertJsonPath('data.qualification_status', 'approved');
    }

    public function test_teachers_directory_filters_results_and_keeps_global_summary(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $approved = User::factory()->create([
            'role' => 'teacher', 'status' => 'inactive', 'first_name' => 'Omar', 'last_name' => 'Saleh',
        ]);
        $pending = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $approved->teacherProfile()->create()->forceFill(['approval_status' => 'approved'])->save();
        $pending->teacherProfile()->create()->forceFill(['approval_status' => 'pending'])->save();

        $this->actingAs($admin, 'web')
            ->getJson('/api/admin/teachers?search=Omar%20Saleh&status=inactive&approval_status=approved&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.id', $approved->id)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.pending', 1)
            ->assertJsonPath('summary.approved', 1)
            ->assertJsonPath('summary.rejected', 0);

        $profile = $pending->teacherProfile()->firstOrFail();
        $this->patchJson("/api/admin/teachers/{$profile->id}/approve")->assertOk();
        $this->patchJson("/api/admin/teachers/{$profile->id}/reject", ['rejection_reason' => 'Duplicate'])
            ->assertConflict();
    }

    private function payload(string $email, string $birthday = '1990-02-01'): array
    {
        return [
            'first_name' => 'Test', 'last_name' => 'Account', 'email' => $email,
            'date_of_birth' => $birthday, 'role' => 'student', 'gender' => 'female',
            'password' => 'Test-password-2026', 'password_confirmation' => 'Test-password-2026',
        ];
    }
}
