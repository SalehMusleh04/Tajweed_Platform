<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeacherProfileTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/teacher/profile';

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_profile_settings_preserve_account_privileges_and_reopen_approval_only_for_qualifications(): void
    {
        $this->getJson(self::PATH)->assertUnauthorized();
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $this->actingAs($student, 'web')->getJson(self::PATH)->assertForbidden();
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        DB::table('teacher_profiles')->insert([
            'user_id' => $teacher->id, 'approval_status' => 'approved', 'approved_at' => now(), 'qualifications' => 'مؤهلات',
        ]);
        $this->actingAs($teacher, 'web')->getJson(self::PATH)->assertOk()
            ->assertJsonPath('data.verification.status', 'approved')->assertJsonPath('data.personal.email', $teacher->email);
        $this->patchJson(self::PATH.'/personal', ['first_name' => 'عمر', 'last_name' => 'علي', 'email' => 'other@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson(self::PATH.'/personal', ['first_name' => ' عمر ', 'last_name' => 'علي', 'role' => 'admin'])
            ->assertNoContent();
        $this->assertDatabaseHas('users', ['id' => $teacher->id, 'first_name' => 'عمر', 'role' => 'teacher']);
        $this->patchJson(self::PATH.'/professional', ['bio' => 'نبذة', 'offers_free_trial' => true, 'qualifications' => 'مؤهلات'])->assertNoContent();
        $this->assertDatabaseHas('teacher_profiles', ['user_id' => $teacher->id, 'approval_status' => 'approved']);
        $this->patchJson(self::PATH.'/professional', ['qualifications' => ' مؤهلات جديدة '])->assertNoContent();
        $this->assertDatabaseHas('teacher_profiles', [
            'user_id' => $teacher->id, 'qualifications' => 'مؤهلات جديدة', 'approval_status' => 'pending', 'approved_at' => null,
        ]);
        DB::table('teacher_profiles')->where('user_id', $teacher->id)->update(['approval_status' => 'rejected']);
        $this->patchJson(self::PATH.'/professional', ['qualifications' => 'مؤهلات بعد الرفض'])->assertNoContent();
        $this->assertDatabaseHas('teacher_profiles', ['user_id' => $teacher->id, 'approval_status' => 'rejected']);
        $this->postJson(self::PATH.'/resubmit')->assertUnprocessable()->assertJsonValidationErrors('documents');
    }

    public function test_documents_are_private_validated_and_available_for_admin_review(): void
    {
        Storage::fake('local');
        [$teacher, $other] = User::factory()->count(2)->create(['role' => 'teacher', 'status' => 'active']);
        $profile = $teacher->teacherProfile()->create(['qualifications' => 'مؤهلات']);
        DB::table('teacher_profiles')->where('id', $profile->id)->update(['approval_status' => 'approved']);
        $this->actingAs($teacher, 'web');
        $this->postJson(self::PATH.'/documents', ['kind' => 'identity', 'documents' => [UploadedFile::fake()->create('bad.txt', 5)]])
            ->assertUnprocessable();
        $this->postJson(self::PATH.'/documents', ['kind' => 'identity', 'documents' => [UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf')]])
            ->assertUnprocessable();
        $this->postJson(self::PATH.'/documents', ['kind' => 'identity', 'documents' => [UploadedFile::fake()->create('id.pdf', 5, 'application/pdf')]])
            ->assertNoContent();
        $this->postJson(self::PATH.'/documents/submit')->assertNoContent();
        $storedPath = $profile->refresh()->identity_document_path;
        Storage::disk('local')->assertExists($storedPath);
        $this->assertSame('pending', $profile->approval_status);
        $this->getJson(self::PATH)->assertOk()
            ->assertJsonPath('data.verification.documents.0', ['kind' => 'identity', 'index' => 0, 'extension' => 'pdf'])
            ->assertDontSee($storedPath);
        $this->get(self::PATH.'/documents/identity/0')->assertDownload('identity-1.pdf');
        $this->postJson(self::PATH.'/documents', [
            'kind' => 'certificates', 'documents' => [UploadedFile::fake()->create('certificate.pdf', 5, 'application/pdf')],
        ])->assertNoContent();
        $this->postJson(self::PATH.'/documents/submit')->assertNoContent();
        $this->get(self::PATH.'/documents/certificates/0')->assertDownload('certificates-1.pdf');
        Storage::disk('local')->assertExists($storedPath);
        $this->actingAs($other, 'web')->getJson(self::PATH.'/documents/identity/0')->assertNotFound();
        $this->getJson("/api/admin/teachers/{$profile->id}/documents/identity/0")->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')->get("/api/admin/teachers/{$profile->id}/documents/identity/0")->assertDownload('identity-1.pdf');
        $this->getJson("/api/admin/teachers/{$profile->id}")->assertOk()
            ->assertJsonPath('data.documents.0.kind', 'identity')->assertDontSee($storedPath);
    }

    public function test_teacher_login_binds_session_to_password_before_private_document_access(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        config(['sanctum.stateful' => ['localhost:5173']]);
        $headers = ['Origin' => 'http://localhost:5173'];
        $this->postJson('/api/account/login', ['email' => $teacher->email, 'password' => 'password'], $headers)
            ->assertOk()->assertSessionHas('password_hash_web');
        $teacher->forceFill(['password' => 'Updated password 123'])->save();
        $this->actingAs($teacher->fresh(), 'web')
            ->getJson(self::PATH.'/documents/identity/0', $headers)->assertUnauthorized();
    }

    public function test_password_change_checks_current_password_and_preserves_the_current_session(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        config(['sanctum.stateful' => ['localhost:5173']]);
        $headers = ['Origin' => 'http://localhost:5173'];
        $this->actingAs($teacher, 'web');
        $fields = ['password' => ' New password 123 ', 'password_confirmation' => ' New password 123 '];
        foreach (["password\0extra", str_repeat('ع', 37)] as $invalid) {
            $this->patchJson(self::PATH.'/password', [...$fields, 'current_password' => $invalid], $headers)
                ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        }
        $this->patchJson(self::PATH.'/password', [...$fields, 'current_password' => 'wrong'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->patchJson(self::PATH.'/password', [...$fields, 'current_password' => 'password'], $headers)->assertNoContent();
        $this->assertTrue(Hash::check($fields['password'], $teacher->fresh()->password));
        $this->getJson(self::PATH, $headers)->assertOk();
    }

    public function test_avatar_upload_keeps_approval_and_hides_the_storage_path(): void
    {
        Storage::fake('local');
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        DB::table('teacher_profiles')->insert(['user_id' => $teacher->id, 'approval_status' => 'approved']);
        $this->actingAs($teacher, 'web');
        $this->postJson(self::PATH.'/avatar', ['avatar' => UploadedFile::fake()->create('photo.svg', 1, 'image/svg+xml')])
            ->assertUnprocessable();
        $this->postJson(self::PATH.'/avatar', ['avatar' => UploadedFile::fake()->create('photo.png', 5, 'image/png')])
            ->assertNoContent();
        $path = $teacher->fresh()->profile_image;
        Storage::disk('local')->assertExists($path);
        $url = $this->getJson(self::PATH)->assertOk()
            ->assertJsonPath('data.verification.status', 'approved')->assertDontSee($path)->json('data.personal.profile_image');
        $this->getJson('/api/teacher/me')->assertOk()->assertJsonPath('data.profile_image', $url);
        $this->postJson(self::PATH.'/avatar', ['avatar' => UploadedFile::fake()->create('next.png', 5, 'image/png')])
            ->assertNoContent();
        $this->assertNotSame($url, $this->getJson('/api/teacher/me')->assertOk()->json('data.profile_image'));
        $this->get(self::PATH.'/avatar')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_saved_documents_stay_private_until_submitted_together(): void
    {
        Storage::fake('local');
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $profile = $teacher->teacherProfile()->create();
        DB::table('teacher_profiles')->where('id', $profile->id)->update(['approval_status' => 'approved']);
        $this->actingAs($teacher, 'web');
        $this->postJson(self::PATH.'/documents/submit')->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->postJson(self::PATH.'/documents', [
            'kind' => 'certificates', 'intent' => 'submit',
            'documents' => [UploadedFile::fake()->create('direct.pdf', 5, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonValidationErrors('intent');
        foreach (['first.pdf', 'second.pdf', 'third.pdf'] as $name) {
            $this->postJson(self::PATH.'/documents', [
                'kind' => 'certificates',
                'documents' => [UploadedFile::fake()->create($name, 5, 'application/pdf')],
            ])->assertNoContent();
        }
        $drafts = $this->getJson(self::PATH)->assertOk()->assertJsonCount(3, 'data.verification.draft_documents')
            ->json('data.verification.draft_documents');
        $removed = self::PATH.'/drafts/certificates/'.$drafts[0]['draft_id'];
        $other = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $this->actingAs($other, 'web')->deleteJson($removed)->assertNotFound();
        $this->actingAs($teacher, 'web')->deleteJson($removed)->assertNoContent();
        $this->deleteJson($removed)->assertNotFound();
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.verification.status', 'approved')
            ->assertJsonPath('data.verification.draft_documents.0.draft_id', $drafts[1]['draft_id'])
            ->assertJsonCount(2, 'data.verification.draft_documents')->assertJsonCount(0, 'data.verification.documents');
        $this->get(self::PATH.'/drafts/certificates/1')->assertDownload('certificates-2.pdf');
        $this->getJson(self::PATH.'/documents/certificates/0')->assertNotFound();

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'web')->getJson("/api/admin/teachers/{$profile->id}")
            ->assertOk()->assertJsonCount(0, 'data.documents');
        $this->getJson("/api/admin/teachers/{$profile->id}/documents/certificates/0")->assertNotFound();
        $this->actingAs($teacher, 'web')->postJson(self::PATH.'/documents/submit')->assertNoContent();
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.verification.status', 'pending')
            ->assertJsonCount(0, 'data.verification.draft_documents')->assertJsonCount(2, 'data.verification.documents');
        $this->postJson(self::PATH.'/documents/submit')->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->deleteJson(self::PATH.'/drafts/certificates/'.$drafts[1]['draft_id'])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')->get("/api/admin/teachers/{$profile->id}/documents/certificates/1")
            ->assertDownload('certificates-2.pdf');
    }

    public function test_rejection_discards_submitted_files_and_new_documents_enable_a_new_review(): void
    {
        Storage::fake('local');
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($teacher, 'web')->postJson(self::PATH.'/documents', [
            'kind' => 'identity', 'documents' => [UploadedFile::fake()->create('old.pdf', 5, 'application/pdf')],
        ])->assertNoContent();
        $this->postJson(self::PATH.'/documents/submit')->assertNoContent();
        $profile = $teacher->teacherProfile()->firstOrFail();
        $path = $profile->identity_document_path;
        $adminPath = "/api/admin/teachers/{$profile->id}";
        $this->actingAs($admin, 'web')->getJson('/api/admin/teachers?approval_status=pending')
            ->assertOk()->assertJsonPath('data.0.id', $profile->id);
        $this->patchJson($adminPath.'/reject', ['rejection_reason' => 'الوثيقة غير واضحة'])->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->getJson($adminPath)->assertOk()->assertJsonCount(0, 'data.documents');
        $this->getJson($adminPath.'/documents/identity/0')->assertNotFound();

        $this->actingAs($teacher, 'web')->getJson(self::PATH)->assertOk()
            ->assertJsonPath('data.verification.status', 'rejected')
            ->assertJsonPath('data.verification.rejection_reason', 'الوثيقة غير واضحة');
        $this->postJson(self::PATH.'/documents/submit')->assertUnprocessable();
        $this->postJson(self::PATH.'/documents', [
            'kind' => 'identity', 'documents' => [UploadedFile::fake()->create('new.pdf', 5, 'application/pdf')],
        ])->assertNoContent();
        $this->postJson(self::PATH.'/documents/submit')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')->get($adminPath.'/documents/identity/0')->assertDownload('identity-1.pdf');
        $this->patchJson($adminPath.'/approve')->assertOk()->assertJsonPath('data.approval_status', 'approved');
    }
}
