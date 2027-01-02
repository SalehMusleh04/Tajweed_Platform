<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Subscription;
use App\Models\TeacherProfile;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class WorkflowNotificationsTest extends TestCase
{
    public function test_notifications_are_committed_scoped_and_deduplicated(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
            $paths = array_filter(glob(database_path('migrations/*.php')), fn ($path) => ! str_contains($path, 'create_levels_table'));
            $this->assertSame(0, Artisan::call('migrate', ['--path' => array_values($paths), '--realpath' => true]));
        } else {
            $this->assertMatchesRegularExpression('/^tajweed_phase14_workflow_[a-f0-9]{12}$/', DB::connection()->getDatabaseName());
        }
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->freezeSecond();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $payer = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(25)]);
        $this->assertNotice($admin, 'teacher.registered');
        $profile = new TeacherProfile();
        $profile->forceFill(['user_id' => $teacher->id, 'approval_status' => 'pending'])->save();
        $this->assertNotice($admin, 'teacher.pending');
        $this->actingAs($admin, 'web')->patchJson("/api/admin/teachers/{$profile->id}/approve")->assertOk();
        $this->assertNotice($teacher, 'teacher.approved');
        $teacher->forceFill(['status' => 'suspended'])->save();
        $teacher->forceFill(['status' => 'active'])->save();
        $this->assertNotice($teacher, 'teacher.account.suspended');
        $this->assertNotice($teacher, 'teacher.account.active');

        $topic = Topic::create(['name' => 'أحكام المدود', 'level' => 'تأسيسي']);
        $title = $topic->curriculumLessons()->create(['title' => 'المد الطبيعي']);
        try {
            DB::transaction(function () use ($teacher, $admin, $title): void {
                $this->newLesson($teacher, $title->id, $title->topic_id)->save();
                $this->assertFalse($admin->notifications()->where('type', 'lesson.pending')->exists());
                throw new RuntimeException('rollback test');
            });
        } catch (RuntimeException $failure) {
            $this->assertSame('rollback test', $failure->getMessage());
        }
        $this->assertFalse($admin->notifications()->where('type', 'lesson.pending')->exists());
        $lesson = $this->newLesson($teacher, $title->id, $title->topic_id);
        DB::transaction(fn () => $lesson->save());
        $this->assertNotice($admin, 'lesson.pending');
        $this->assertFalse($teacher->notifications()->where('type', 'lesson.pending')->exists());
        $legacy = $teacher->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'lesson.pending', 'data' => ['title' => 'إشعار قديم'],
        ]);
        $lesson->status = 'approved';
        $lesson->save();
        $this->assertNotice($teacher, 'lesson.approved');
        $title->update(['is_active' => false]);
        $this->assertNotice($teacher, 'curriculum.deactivated');

        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'خطة اختبارية', 'price_jod' => 20, 'credits' => 30]);
        $subscription = new Subscription();
        $subscription->forceFill(['owner_id' => $payer->id, 'plan_id' => $plan, 'credits_total' => 30,
            'starts_at' => now()->subMonth(), 'expires_at' => now()->addDays(2), 'status' => 'active'])->save();
        $this->assertNotice($payer, 'subscription.active');
        $payment = new Payment();
        $payment->forceFill(['payer_id' => $payer->id, 'plan_id' => $plan,
            'subscription_id' => $subscription->id, 'amount' => 20, 'status' => 'failed'])->save();
        $this->assertNotice($payer, 'payment.failed');
        $payment->status = 'succeeded';
        $payment->save();
        $this->assertNotice($payer, 'payment.succeeded');
        $booking = new Booking();
        $booking->forceFill(['lesson_id' => $lesson->id, 'booked_by_id' => $payer->id, 'student_id' => $student->id,
            'subscription_id' => $subscription->id, 'starts_at' => now()->addMinutes(35), 'ends_at' => now()->addMinutes(65),
            'status' => 'reserved', 'price_credits' => 4])->save();
        foreach ([$teacher, $student, $payer] as $recipient) {
            $this->assertNotice($recipient, 'booking.created');
        }
        $this->assertFalse($admin->notifications()->where('type', 'booking.created')->exists());
        $booking->forceFill(['status' => 'confirmed', 'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addHour(), 'meeting_url' => 'https://meeting.example.test/lesson'])->save();
        foreach (['booking.confirmed', 'booking.rescheduled', 'booking.meeting'] as $event) {
            $this->assertNotice($student, $event);
        }
        $this->artisan('notifications:remind')->assertSuccessful();
        $this->artisan('notifications:remind')->assertSuccessful();
        foreach ([$teacher, $student, $payer] as $recipient) {
            $this->assertSame(1, $recipient->notifications()->where('type', 'booking.reminder')->count());
        }
        $this->assertSame(1, $payer->notifications()->where('type', 'subscription.expiring')->count());
        $booking->forceFill(['starts_at' => now()->addMinutes(20), 'ends_at' => now()->addMinutes(50)])->save();
        $this->artisan('notifications:remind')->assertSuccessful();
        $this->assertSame(2, $student->notifications()->where('type', 'booking.reminder')->count());
        $booking->forceFill(['status' => 'cancelled', 'starts_at' => now()->addMinutes(10)])->save();
        $this->artisan('notifications:remind')->assertSuccessful();
        $this->assertSame(2, $student->notifications()->where('type', 'booking.reminder')->count());
        $booking->status = 'disputed';
        $booking->save();
        $this->assertNotice($admin, 'booking.disputed');
        $booking->status = 'completed';
        $booking->save();
        $this->assertNotice($student, 'booking.dispute_resolved');
        (new Review())->forceFill(['booking_id' => $booking->id, 'reviewer_id' => $student->id,
            'teacher_id' => $teacher->id, 'rating' => 5])->save();
        $this->assertNotice($teacher, 'review.created');
        DB::table('subscriptions')->where('id', $subscription->id)->update(['expires_at' => now()->subDay()]);
        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->assertSame(1, $payer->notifications()->where('type', 'subscription.expired')->count());

        $notice = $student->unreadNotifications()->firstOrFail();
        $other = $teacher->unreadNotifications()->firstOrFail();
        $this->actingAs($student, 'web');
        $this->getJson('/api/notifications')->assertOk()->assertJsonMissing(['id' => $other->id]);
        $this->patchJson("/api/notifications/{$other->id}/read")->assertNotFound();
        $this->patchJson("/api/notifications/{$notice->id}/read")->assertNoContent();
        $this->assertNotNull($notice->fresh()->read_at);
        $this->patchJson("/api/notifications/{$notice->id}/read")->assertNoContent();
        $this->getJson('/api/notifications?state=read')->assertOk()->assertJsonPath('data.0.id', $notice->id);
        $this->getJson('/api/notifications?state=unread')->assertOk()->assertJsonMissing(['id' => $notice->id]);
        $this->getJson('/api/notifications?limit=5')->assertOk()->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.data.message', null)->assertJsonPath('data.0.data.title', null);
        $this->patchJson('/api/notifications/read-all')->assertNoContent();
        $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread_count', 0);
        $this->assertNull($other->fresh()->read_at);
        $minor = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(13)]);
        $financial = $minor->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'payment.succeeded',
            'data' => ['title' => 'عملية دفع', 'entity' => 'payment', 'entity_id' => $payment->id],
        ]);
        $this->actingAs($minor, 'web')->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $financial->id);
        $this->patchJson("/api/notifications/{$financial->id}/read")->assertNoContent();

        $ids = [];
        for ($i = 0; $i < 20; $i++) {
            $notice = $teacher->notifications()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'lesson.approved', 'data' => ['title' => 'عرض منهجي'],
            ]);
            $ids[] = $notice->id;
        }
        $this->actingAs($teacher, 'web');
        $first = $this->getJson('/api/notifications')->assertOk()->assertJsonCount(15, 'data')
            ->assertJsonMissing(['id' => $legacy->id])->json();
        $cursor = $first['meta']['next_cursor'];
        $this->assertIsString($cursor);
        $second = $this->getJson('/api/notifications?cursor='.urlencode($cursor))->assertOk()->json('data');
        $this->assertSame([], array_intersect(array_column($first['data'], 'id'), array_column($second, 'id')));
        $this->patchJson("/api/notifications/{$legacy->id}/read")->assertNotFound();
        $this->getJson('/api/notifications/unread-count')->assertJsonPath(
            'data.unread_count', $teacher->unreadNotifications()->whereKeyNot($legacy->id)->count()
        );
    }

    private function assertNotice(User $user, string $type): void
    {
        $this->assertTrue($user->notifications()->where('type', $type)->exists(), $type);
    }

    private function newLesson(User $teacher, int $titleId, int $topicId): \App\Models\Lesson
    {
        return $teacher->lessons()->make([
            'curriculum_lesson_id' => $titleId, 'topic_id' => $topicId, 'title' => 'المد الطبيعي',
            'description' => 'تطبيق عملي', 'duration_minutes' => 30, 'price_credits' => 4,
        ])->forceFill(['status' => 'pending']);
    }
}
