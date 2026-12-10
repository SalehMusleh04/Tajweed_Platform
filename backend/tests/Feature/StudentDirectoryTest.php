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

    public function test_admin_can_filter_students_by_guardian_and_status_with_global_counts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $parent = User::factory()->create(['role' => 'parent', 'first_name' => 'Omar', 'last_name' => 'Saleh']);
        $child = User::factory()->create(['role' => 'student', 'status' => 'active', 'parent_id' => $parent->id]);
        $student = User::factory()->create(['role' => 'student', 'status' => 'suspended']);

        $this->getJson('/api/admin/students?per_page=10')->assertUnauthorized();
        $this->actingAs($parent)->getJson('/api/admin/students?per_page=10')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/admin/students?per_page=1&has_parent=1&status=active&search=Omar%20Saleh')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $child->id)
            ->assertJsonPath('data.0.parent.id', $parent->id)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.suspended', 1)
            ->assertJsonPath('summary.linked', 1);

        $this->getJson('/api/admin/students?per_page=1&has_parent=0')
            ->assertOk()->assertJsonPath('data.0.id', $student->id);
        $this->getJson('/api/admin/students?per_page=1&page=2')
            ->assertOk()->assertJsonPath('pagination.current_page', 2)->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/students')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('pagination');

        $this->getJson("/api/admin/students/{$child->id}")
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
