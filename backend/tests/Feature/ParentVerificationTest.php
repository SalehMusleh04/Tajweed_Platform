<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ParentVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = ['Origin' => 'http://localhost:5173'];
    private const PATH = '/api/account/parent-verification';

    public function test_registration_boundaries_and_signed_parent_email_verification(): void
    {
        Notification::fake();
        $this->travelTo(now('Asia/Amman')->setTime(12, 0));
        config(['sanctum.stateful' => ['localhost:5173']]);
        $today = now('Asia/Amman')->toImmutable()->startOfDay();
        $payload = [
            'first_name' => 'أحمد', 'last_name' => 'حسن', 'email' => 'parent@example.test',
            'role' => 'parent', 'gender' => 'male', 'password' => 'parent-password', 'password_confirmation' => 'parent-password',
        ];
        $birthday = $today->subYearsNoOverflow(24);
        $this->postJson('/api/account/register', [...$payload, 'date_of_birth' => $birthday->addDay()->toDateString()], self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
        $this->postJson('/api/account/register', [...$payload, 'date_of_birth' => $today->addDay()->toDateString()], self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
        $this->postJson('/api/account/register', [...$payload, 'date_of_birth' => '2000-02-30'], self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
        $this->postJson('/api/account/register', [...$payload, 'date_of_birth' => $birthday->toDateString(),
            'verification_status' => 'approved'], self::HEADERS)->assertUnprocessable()->assertJsonValidationErrors('verification_status');
        $this->postJson('/api/account/register', [...$payload, 'date_of_birth' => $birthday->toDateString()], self::HEADERS)->assertCreated();
        $parent = User::where('email', $payload['email'])->firstOrFail();
        Notification::assertSentTo($parent, VerifyEmail::class);
        $this->assertSame('not_submitted', $parent->verification_status);
        $this->assertNull($parent->email_verified_at);

        $studentBirthday = $today->subYearsNoOverflow(11);
        $this->travel(2)->minutes();
        $this->postJson('/api/account/register', ['role' => 'student', 'date_of_birth' => $studentBirthday->addDay()->toDateString()], self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_required');
        $this->assertSame(1, User::count());
        $this->postJson('/api/account/register', [...$payload, 'role' => 'student', 'email' => 'student@example.test',
            'date_of_birth' => $studentBirthday->toDateString()], self::HEADERS)->assertCreated();

        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), [
            'id' => $parent->id, 'hash' => sha1($parent->email),
        ]);
        $this->get($link)->assertForbidden();
        $this->actingAs($parent, 'web')->get($link.'&tampered=1')->assertForbidden();
        $this->get($link)->assertRedirect();
        $this->assertTrue($parent->fresh()->hasVerifiedEmail());
    }

    public function test_submission_review_replacement_and_document_authorization(): void
    {
        Storage::fake('local');
        Notification::fake();
        $parent = User::factory()->unverified()->create(['role' => 'parent', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'parent', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $adminPath = '/api/admin/parent-verifications/'.$parent->id;
        $this->actingAs($parent, 'web');
        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.verification_status', 'not_submitted');
        $this->postJson(self::PATH, ['guardian_declaration' => '1', 'document' => $this->pdf()])->assertForbidden();
        $parent->markEmailAsVerified();
        $this->postJson(self::PATH, ['document' => $this->pdf()])
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_declaration');
        $this->postJson(self::PATH, ['guardian_declaration' => '1',
            'document' => UploadedFile::fake()->createWithContent('fake.pdf', 'not a PDF')])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->postJson(self::PATH, ['guardian_declaration' => '1', 'document' => $this->pdf()->size(5121)])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->submit()->assertCreated()->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonMissingPath('data.parent_identity_document_path');
        $first = $parent->fresh()->parent_identity_document_path;
        Storage::disk('local')->assertExists($first);
        $this->submit()->assertConflict();
        $this->assertSame([$first], Storage::disk('local')->allFiles());
        $this->actingAs($parent->fresh(), 'web');
        $this->get(self::PATH.'/document')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->patchJson($adminPath.'/approve')->assertForbidden();
        $this->assertSame(1, $admin->notifications()->where('type', 'parent.verification.submitted')->count());
        $this->assertSame(0, $other->notifications()->count());

        auth()->forgetGuards();
        $this->actingAs($other, 'web')->get(self::PATH.'/document')->assertNotFound();
        $this->getJson($adminPath.'/document')->assertForbidden();
        auth()->forgetGuards();
        $this->actingAs($admin, 'web')->getJson('/api/admin/parent-verifications?verification_status=pending')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->get($adminPath.'/document')->assertOk();
        $this->patchJson($adminPath.'/reject')->assertUnprocessable()->assertJsonValidationErrors('rejection_reason');
        $this->patchJson($adminPath.'/reject', ['rejection_reason' => 'الصورة غير واضحة.'])
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.verification_status', 'rejected');
        $this->patchJson($adminPath.'/approve')->assertConflict();
        $this->assertSame(1, $parent->notifications()->where('type', 'parent.verification.rejected')->count());

        $this->actingAs($parent->fresh(), 'web');
        $this->getJson(self::PATH)->assertJsonPath('data.rejection_reason', 'الصورة غير واضحة.');
        $this->travel(2)->minutes();
        $this->submit()->assertCreated();
        Storage::disk('local')->assertMissing($first);
        $second = $parent->fresh()->parent_identity_document_path;
        config(['parent_verification.keep_reviewed_document' => false]);
        auth()->forgetGuards();
        $this->actingAs($admin, 'web')->patchJson($adminPath.'/approve')
            ->assertOk()->assertJsonPath('data.verification_status', 'approved')->assertJsonPath('data.has_document', false);
        $this->patchJson($adminPath.'/approve')->assertConflict();
        $this->assertSame($admin->id, $parent->fresh()->verified_by);
        $this->assertNull($parent->fresh()->rejection_reason);
        $this->assertSame(1, $parent->notifications()->where('type', 'parent.verification.approved')->count());
        Storage::disk('local')->assertMissing($second);
    }

    private function submit(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(self::PATH, ['guardian_declaration' => '1', 'document' => $this->pdf()]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('identity.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    }
}
