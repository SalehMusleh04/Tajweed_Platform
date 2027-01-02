<?php

namespace Tests\Feature;

use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_adult_student_and_teacher_exchange_persisted_messages_with_receipts_and_notifications(): void
    {
        $student = User::factory()->create([
            'role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01',
            'email_verified_at' => now(),
        ]);
        $teacher = User::factory()->create([
            'role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01',
            'email_verified_at' => now(),
        ]);
        $teacher->teacherProfile()->create()->forceFill(['approval_status' => 'approved'])->save();

        $this->actingAs($student, 'web')
            ->postJson("/api/messages/{$teacher->id}", ['body' => 'Student hello'])
            ->assertCreated()->assertJsonPath('data.body', 'Student hello');
        $this->assertDatabaseHas('messages', [
            'sender_id' => $student->id, 'receiver_id' => $teacher->id, 'body' => 'Student hello',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $teacher->id, 'type' => 'message.received',
        ]);

        $this->actingAs($teacher, 'web')
            ->getJson("/api/messages/{$student->id}")
            ->assertOk()->assertJsonPath('data.data.0.body', 'Student hello');
        $this->getJson('/api/messages/unread-count')->assertJsonPath('data.count', 1);
        $this->patchJson("/api/messages/{$student->id}/read", [])->assertNoContent();
        $this->getJson('/api/messages/unread-count')->assertJsonPath('data.count', 0);

        $this->postJson("/api/messages/{$student->id}", ['body' => 'Teacher reply'])
            ->assertCreated()->assertJsonPath('data.body', 'Teacher reply');
        $this->actingAs($student, 'web')
            ->getJson("/api/messages/{$teacher->id}")
            ->assertOk()->assertJsonPath('data.data.0.body', 'Teacher reply');
        $this->getJson('/api/messages/conversations')->assertOk()
            ->assertJsonPath('data.0.participant.id', $teacher->id)
            ->assertJsonPath('data.0.unread_count', 1);
    }

    public function test_daily_limit_counts_distinct_new_conversations_even_after_replies(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
        $this->actingAs($student, 'web');
        for ($index = 1; $index <= 11; $index++) {
            $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
            (new TeacherProfile)->forceFill(['user_id' => $teacher->id, 'approval_status' => 'approved'])->save();
            $response = $this->postJson("/api/messages/{$teacher->id}", ['body' => 'Synthetic introduction']);
            if ($index === 11) {
                $response->assertTooManyRequests();
                continue;
            }
            $response->assertCreated();
            $teacher->sentMessages()->create(['receiver_id' => $student->id, 'body' => 'Synthetic response']);
        }
        $this->assertSame(10, $student->sentMessages()->count());
    }

    public function test_adult_student_can_initiate_and_persistent_block_prevents_replies(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
        $profile = new TeacherProfile;
        $profile->forceFill(['user_id' => $teacher->id, 'approval_status' => 'approved'])->save();
        $this->actingAs($teacher)->postJson("/api/messages/{$student->id}", ['body' => 'Hello'])->assertForbidden();
        $this->actingAs($student)->postJson("/api/messages/{$teacher->id}", ['body' => 'Hello'])->assertCreated();
        $this->postJson("/api/messages/{$teacher->id}", ['body' => 'Hello'])->assertTooManyRequests();
        $this->postJson("/api/messages/{$teacher->id}/block")->assertOk();
        $this->assertContains($teacher->id, $student->fresh()->messaging_blocked_user_ids);
        $this->actingAs($teacher->fresh())->postJson("/api/messages/{$student->id}", ['body' => 'Reply'])->assertForbidden();
        $this->getJson('/api/messages/unread-count')->assertJsonPath('data.count', 1);
        $this->patchJson("/api/messages/{$student->id}/read")->assertNoContent();
        $this->getJson('/api/messages/unread-count')->assertJsonPath('data.count', 0);
        $this->deleteJson("/api/messages/{$teacher->id}/block")->assertOk();
        $this->assertSame([], $student->fresh()->messaging_blocked_user_ids);
        $this->actingAs($student->fresh(), 'web')->postJson("/api/messages/{$teacher->id}", ['body' => 'Restored'])->assertCreated();
        $student->forceFill(['date_of_birth' => now()->subYears(15)])->save();
        $this->actingAs($student->fresh())->getJson('/api/messages/conversations')->assertForbidden();
    }
}
