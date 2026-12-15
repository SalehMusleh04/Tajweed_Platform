<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MyLearningTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTE = '/api/student/my-learning';

    public function test_access_empty_state_and_financial_authorization(): void
    {
        $this->getJson(self::ROUTE)->assertUnauthorized();
        foreach (['teacher', 'parent', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'status' => 'active']), 'web')
                ->getJson(self::ROUTE)->assertForbidden();
        }

        $student = $this->student();
        $this->actingAs($student, 'web')->getJson(self::ROUTE)->assertOk()
            ->assertJsonPath('data.first_name', $student->first_name)->assertJsonPath('data.next_lesson', null)
            ->assertJsonPath('data.upcoming', [])->assertJsonPath('data.credits', null)
            ->assertJsonPath('data.can_purchase', true)->assertJsonPath('data.trial_eligible', true);
        $this->getJson(self::ROUTE.'/progress')->assertOk()->assertExactJson(['data' => null]);

        $minor = $this->student(['date_of_birth' => now()->subYears(14)]);
        $this->subscription($minor);
        $this->actingAs($minor, 'web')->getJson(self::ROUTE)->assertOk()
            ->assertJsonPath('data.trial_eligible', false)->assertJsonPath('data.can_book', false)
            ->assertJsonPath('data.can_purchase', false)->assertJsonMissingPath('data.credits');

        $this->actingAs($this->student(['email_verified_at' => null]), 'web')->getJson(self::ROUTE)->assertOk()
            ->assertJsonPath('data.can_purchase', false)->assertJsonMissingPath('data.credits');
    }

    public function test_upcoming_lessons_are_bounded_sorted_and_private(): void
    {
        $student = $this->student(['timezone' => 'Europe/London']);
        $other = $this->student();
        [$offer] = $this->offering();
        $last = $this->booking($student, $offer, 70, 'reserved');
        $trial = $this->booking($student, $offer, 40, 'confirmed', ['is_trial' => true, 'ends_at' => now()->addMinutes(70)]);
        $third = $this->booking($student, $offer, 60, 'confirmed');
        $same = $this->booking($student, $offer, 60, 'reserved');
        $this->booking($student, $offer, 80, 'reserved');
        $this->booking($student, $offer, 5, 'cancelled');
        $this->booking($student, $offer, 10, 'completed');
        $foreign = $this->booking($other, $offer, 11, 'confirmed');
        $this->actingAs($student, 'web')->getJson(self::ROUTE)->assertOk()
            ->assertJsonPath('data.timezone', 'Europe/London')->assertJsonPath('data.next_lesson.id', $trial)
            ->assertJsonPath('data.next_lesson.is_trial', true)->assertJsonPath('data.next_lesson.title', 'عنوان المنهج')
            ->assertJsonPath('data.next_lesson.duration', 30)->assertJsonPath('data.trial_eligible', false)
            ->assertJsonCount(3, 'data.upcoming')->assertJsonPath('data.upcoming.0.id', $third)
            ->assertJsonPath('data.upcoming.0.is_trial', false)->assertJsonPath('data.upcoming.1.id', $same)
            ->assertJsonPath('data.upcoming.2.id', $last)->assertJsonMissingPath('data.next_lesson.meeting_url')
            ->assertJsonMissingPath('data.next_lesson.teacher.email');
        $this->getJson(self::ROUTE.'/bookings/'.$foreign)->assertNotFound();
        $this->getJson(self::ROUTE.'/bookings/'.$trial)->assertOk()->assertJsonPath('data.meeting_url', null);
        $this->travel(30)->minutes();
        $this->getJson(self::ROUTE.'/bookings/'.$trial)->assertOk()->assertJsonPath('data.meeting_url', 'https://example.test/private');
        $this->getJson(self::ROUTE.'/bookings/'.$last)->assertOk()->assertJsonPath('data.meeting_url', null);
        $this->travel(41)->minutes();
        $this->getJson(self::ROUTE.'/bookings/'.$trial)->assertOk()->assertJsonPath('data.meeting_url', null);
    }

    public function test_progress_only_uses_finalized_canonical_assessments_and_credits_follow_validity(): void
    {
        $student = $this->student();
        [$offer, $topic, $title] = $this->offering();
        [$anotherOffer] = $this->offering($topic, $title);
        DB::table('curriculum_lessons')->insert(['topic_id' => $topic, 'title' => 'عنوان آخر']);
        $this->subscription($student);
        $this->actingAs($student, 'web')->getJson(self::ROUTE)->assertOk()
            ->assertJsonPath('data.credits.status', 'active')->assertJsonPath('data.credits.credits_available', '6.50')
            ->assertJsonPath('data.credits.credits_reserved', '2.25')->assertJsonMissingPath('data.credits.credits_used');

        $this->booking($student, $offer, -70, 'completed');
        $this->getJson(self::ROUTE.'/progress')->assertOk()->assertExactJson(['data' => null]);
        foreach ([[$offer, -120, 'completed', 'in_progress', 'أقدم'],
            [$anotherOffer, -100, 'completed', 'mastered', 'راجع الإظهار'],
            [$offer, -80, 'awaiting_approval', 'in_progress', 'غير معتمد']] as [$id, $time, $state, $mastery, $recommendation]) {
            Booking::findOrFail($this->booking($student, $id, $time, $state))->lessonProgress()->create([
                'mastery_status' => $mastery, 'understanding_level' => 'good',
                'recommendations' => $recommendation, 'teacher_notes' => 'ملاحظات مفصّلة',
            ]);
        }
        $this->getJson(self::ROUTE.'/progress')->assertOk()->assertJsonPath('data.title', 'عنوان المنهج')
            ->assertJsonPath('data.recommendations', 'راجع الإظهار')->assertJsonPath('data.level', 'تأسيسي')
            ->assertJsonPath('data.curriculum_progress.mastered', 1)->assertJsonPath('data.curriculum_progress.total', 2)
            ->assertJsonPath('data.curriculum_progress.percentage', 50)->assertJsonPath('data.topic_progress.mastered', 1)
            ->assertJsonMissingPath('data.teacher_notes');

        $this->travel(2)->days();
        $this->getJson(self::ROUTE)->assertOk()->assertJsonPath('data.credits.status', 'expired')
            ->assertJsonMissingPath('data.credits.credits_available')->assertJsonPath('data.can_purchase', true);
    }

    private function student(array $fields = []): User
    {
        return User::factory()->create($fields + ['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(24)]);
    }

    private function offering(?int $topic = null, ?int $title = null): array
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $topic ??= DB::table('topics')->insertGetId(['name' => 'الإظهار', 'level' => 'تأسيسي']);
        $title ??= DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => 'عنوان المنهج']);
        $offer = DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic,
            'curriculum_lesson_id' => $title, 'title' => 'عنوان العرض', 'description' => 'وصف', 'duration_minutes' => 45,
            'price_credits' => 4, 'status' => 'approved']);
        return [$offer, $topic, $title];
    }

    private function booking(User $student, int $offer, int $offset, string $status, array $fields = []): int
    {
        return DB::table('bookings')->insertGetId($fields + ['student_id' => $student->id, 'booked_by_id' => $student->id,
            'lesson_id' => $offer, 'status' => $status, 'price_credits' => 4,
            'starts_at' => now()->addMinutes($offset), 'ends_at' => now()->addMinutes($offset + 45),
            'teacher_confirmed_at' => now()->subDay(), 'completed_at' => $status === 'completed' ? now() : null,
            'meeting_url' => 'https://example.test/private']);
    }

    private function subscription(User $student): void
    {
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'خطة', 'price_jod' => 10, 'credits' => 10]);
        DB::table('subscriptions')->insert(['owner_id' => $student->id, 'plan_id' => $plan, 'credits_total' => 10,
            'credits_reserved' => 2.25, 'credits_used' => 1.25, 'starts_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
    }
}
