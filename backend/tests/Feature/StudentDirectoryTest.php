<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_admin_can_filter_students_by_name_and_status_with_global_counts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $matched = User::factory()->create(['role' => 'student', 'status' => 'active', 'first_name' => 'Omar', 'last_name' => 'Saleh']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'suspended']);

        $this->getJson('/api/admin/students?per_page=10')->assertUnauthorized();
        $this->actingAs($teacher)->getJson('/api/admin/students?per_page=10')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/admin/students?per_page=1&status=active&search=Omar%20Saleh')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matched->id)
            ->assertJsonMissingPath('data.0.parent')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.suspended', 1)
            ->assertJsonMissingPath('summary.linked');

        $this->getJson('/api/admin/students?per_page=1')
            ->assertOk()->assertJsonPath('data.0.id', $student->id);
        $this->getJson('/api/admin/students?per_page=1&page=2')
            ->assertOk()->assertJsonPath('pagination.current_page', 2)->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/students')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('pagination');

        $this->getJson("/api/admin/students/{$matched->id}")
            ->assertOk()
            ->assertJsonPath('data.student_bookings_count', 0)
            ->assertJsonPath('data.subscriptions_count', 0)
            ->assertJsonMissingPath('data.password');
    }

    public function test_admin_can_suspend_and_reactivate_student_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $student->createToken('fixture');
        DB::table('sessions')->insert([
            'id' => 'fixture-student', 'user_id' => $student->id, 'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        $url = "/api/admin/students/{$student->id}";
        $this->actingAs($admin)->patchJson("{$url}/suspend")
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertDatabaseMissing('sessions', ['id' => 'fixture-student']);
        $this->assertSame(0, $student->tokens()->count());
        $this->patchJson("{$url}/suspend")->assertConflict();
        $this->patchJson("{$url}/activate")->assertOk()->assertJsonPath('data.status', 'active');
    }
}
