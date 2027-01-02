<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_catalog_is_unique_and_includes_titles_without_offers(): void
    {
        $this->seed(\Database\Seeders\CurriculumSeeder::class);
        $levels = $this->getJson('/api/curriculum')->assertOk()->assertJsonCount(3, 'data')->json('data');
        $this->assertSame(['foundation', 'intermediate', 'advanced'], array_column($levels, 'key'));
        $this->assertSame(14, array_sum(array_column($levels, 'topic_count')));
        $this->assertSame(55, array_sum(array_column($levels, 'lesson_count')));
        $topic = $this->getJson('/api/curriculum/levels/foundation')->assertOk()->json('data.topics.0.id');
        $url = '/api/curriculum/levels/foundation/topics/'.$topic;
        $data = $this->getJson($url)->assertOk()->assertJsonPath('data.lessons.0.has_offers', false)->assertJsonMissingPath('data.progress')->json('data');
        $this->assertSame(count($data['lessons']), count(array_unique(array_column($data['lessons'], 'id'))));
        $this->getJson('/api/curriculum/levels/advanced/topics/'.$topic)->assertNotFound();
        $this->getJson('/api/curriculum/levels/invalid')->assertNotFound();
        $this->getJson('/api/curriculum/levels/foundation/topics/9999')->assertNotFound();
        DB::table('curriculum_lessons')->where('id', $data['lessons'][0]['id'])->update(['is_active' => false]);
        $this->getJson($url)->assertJsonCount(count($data['lessons']) - 1, 'data.lessons');
        DB::table('topics')->where('id', $topic)->update(['is_active' => false]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_curriculum_id_matches_the_same_offer_and_progress_is_own_and_deduplicated(): void
    {
        $teacher = $this->teacher();
        [$topic, $first] = $this->offer($teacher, 'عنوان مطابق', 30, 8);
        [, $other] = $this->offer($teacher, 'عنوان آخر', 45, 2);
        $curriculumId = DB::table('lessons')->where('id', $first)->value('curriculum_lesson_id');
        $row = (array) DB::table('lessons')->where('id', $first)->first();
        unset($row['id']);
        $second = DB::table('lessons')->insertGetId(array_replace($row, ['duration_minutes' => 60, 'price_credits' => 6]));
        DB::table('lessons')->insert(array_replace($row, ['duration_minutes' => 45, 'price_credits' => 1, 'status' => 'pending']));
        $url = '/api/teacher-discovery?curriculum_lesson_id='.$curriculumId;
        $this->getJson($url)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.price', '6.00')
            ->assertJsonPath('data.0.duration', 60)->assertJsonPath('curriculum_context.id', $curriculumId);
        $this->getJson($url.'&duration=45&max_price=3')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($url.'&duration=30')->assertOk()->assertJsonPath('data.0.price', '8.00');
        $this->getJson('/api/teacher-discovery/'.$teacher->id.'/lessons?curriculum_lesson_id='.$curriculumId)
            ->assertOk()->assertJsonPath('total', 2)->assertJsonMissing(['id' => $other]);

        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $otherStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        foreach ([$first, $second] as $index => $offer) {
            $booking = DB::table('bookings')->insertGetId(['lesson_id' => $offer, 'student_id' => $student->id,
                'booked_by_id' => $student->id, 'starts_at' => now()->subDays(3 - $index), 'ends_at' => now()->subDays(2 - $index),
                'teacher_confirmed_at' => now()->subDays(4), 'completed_at' => now()->subDay(), 'price_credits' => 8, 'status' => 'completed']);
            DB::table('lesson_progress')->insert(['booking_id' => $booking, 'understanding_level' => 'good',
                'mastery_status' => $index === 0 ? 'in_progress' : 'mastered', 'teacher_notes' => 'private']);
        }
        $progress = '/api/curriculum/progress?topic_id='.$topic;
        $this->getJson($progress)->assertUnauthorized();
        $this->actingAs($student, 'web')->getJson($progress)->assertOk()->assertJsonPath('data.completed', 1)
            ->assertJsonPath('data.lessons.0.status', 'completed')->assertJsonMissingPath('data.lessons.0.teacher_notes');
        $this->actingAs($otherStudent, 'web')->getJson($progress.'&student_id='.$student->id)->assertOk()
            ->assertJsonPath('data.lessons.0.status', 'not_started');
        $this->actingAs($teacher, 'web')->getJson($progress)->assertForbidden();
        $this->assertDatabaseCount('bookings', 2);
    }

    private function teacher(array $user = [], array $profile = []): User
    {
        $teacher = User::factory()->create($user + ['role' => 'teacher', 'status' => 'active']);
        $teacher->teacherProfile()->forceCreate($profile + [
            'approval_status' => 'approved', 'experience_years' => 5, 'qualifications' => 'إجازة',
            'identity_document_path' => 'private/identity.pdf',
        ]);
        return $teacher;
    }

    private function offer(User $teacher, string $name, int $duration = 30, int $price = 5, string $level = 'تأسيسي', string $status = 'approved'): array
    {
        $topic = DB::table('topics')->insertGetId(['name' => $name, 'level' => $level]);
        $title = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => $name]);
        $lesson = DB::table('lessons')->insertGetId([
            'teacher_id' => $teacher->id, 'topic_id' => $topic, 'curriculum_lesson_id' => $title,
            'title' => $name, 'description' => 'شرح', 'price_credits' => $price,
            'duration_minutes' => $duration, 'status' => $status, 'is_active' => true,
        ]);
        return [$topic, $lesson];
    }

    public function test_visibility_whitelist_and_matching_lesson_filters(): void
    {
        $teacher = $this->teacher(['first_name' => 'نور', 'last_name' => 'Ahmad', 'gender' => 'female'], ['offers_free_trial' => true]);
        [$topic] = $this->offer($teacher, 'موضوع أول', 30, 5);
        $this->offer($teacher, 'موضوع ثان', 60, 12, 'متقدم');
        $this->offer($teacher, 'موضوع خاص', 45, 1, 'تأسيسي', 'pending');
        $this->offer($this->teacher(['status' => 'suspended']), 'معلّم موقوف');
        $this->offer($this->teacher([], ['approval_status' => 'pending']), 'معلّم غير معتمد');
        $deleted = $this->teacher();
        $this->offer($deleted, 'معلّم محذوف');
        $deleted->delete();

        $url = '/api/teacher-discovery';
        $this->getJson($url.'?'.http_build_query(['q' => 'نور ahmad', 'levels' => ['تأسيسي'], 'topics' => [$topic],
            'duration' => 30, 'max_price' => 6, 'gender' => 'female', 'trial' => 1, 'experience' => '3-5']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $teacher->id)
            ->assertJsonPath('data.0.price', '5.00')->assertJsonPath('data.0.trial_eligible', null)
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.identity_document_path')
            ->assertJsonMissingPath('data.0.qualification_documents')->assertJsonMissingPath('data.0.profile_image');
        $this->getJson($url.'?'.http_build_query(['levels' => ['تأسيسي'], 'duration' => 60]))
            ->assertOk()->assertJsonPath('total', 0);
        $this->getJson($url.'?duration=45')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($url.'?duration=20&min_price=10&max_price=2')->assertUnprocessable();
        $this->getJson($url.'/'.$teacher->id)->assertOk()->assertJsonPath('data.name', 'نور Ahmad')
            ->assertJsonPath('data.starting_offer.duration', 30)->assertJsonMissingPath('data.identity_document_path');
        $this->getJson($url.'/'.$deleted->id)->assertNotFound();
    }

    public function test_sorted_pages_are_stable_and_price_uses_matching_offerings(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $teacher = $this->teacher();
            $this->offer($teacher, 'موضوع '.$i, 30, 20 - $i);
        }
        $this->offer($teacher, 'سعر غير مطابق', 60, 1);
        $url = '/api/teacher-discovery';
        $this->getJson($url.'?sort=price_asc&duration=30')->assertOk()->assertJsonPath('total', 11)
            ->assertJsonPath('data.0.price', '10.00')->assertJsonCount(10, 'data');
        $first = $this->getJson($url)->assertOk()->json('data');
        $this->assertSame($first, $this->getJson($url)->assertOk()->json('data'));
        $this->getJson($url.'?page=30')->assertOk()->assertJsonPath('current_page', 2)->assertJsonCount(1, 'data');
    }

    public function test_slots_exclude_notice_disabled_periods_and_conflicts_and_include_trial_entitlement(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'UTC'));
        $teacher = $this->teacher([], ['offers_free_trial' => true]);
        [, $lesson] = $this->offer($teacher, 'التجويد');
        $teacher->teacherAvailabilities()->create(['day_of_week' => 1, 'start_time' => '12:30:00', 'end_time' => '15:00:00', 'is_available' => true]);
        $teacher->teacherAvailabilities()->create(['specific_date' => '2026-12-14', 'start_time' => '14:00:00', 'end_time' => '15:00:00', 'is_available' => false]);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
        DB::table('bookings')->insert([
            'lesson_id' => $lesson, 'student_id' => $student->id, 'booked_by_id' => $student->id,
            'starts_at' => '2026-12-14 10:00:00', 'ends_at' => '2026-12-14 10:30:00',
            'price_credits' => 0, 'is_trial' => true, 'status' => 'confirmed',
        ]);
        $url = '/api/teacher-discovery';
        $this->getJson($url.'/'.$teacher->id.'/slots?date=2026-12-14')->assertOk()
            ->assertExactJson(['data' => [['starts_at' => '2026-12-14T10:30:00.000000Z', 'duration' => 30, 'lesson_id' => $lesson]]]);
        $this->getJson($url.'?date=2026-12-15')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($url.'?date=2027-01-14')->assertUnprocessable();
        $this->actingAs($student, 'web')->getJson($url.'?date=2026-12-14&trial=1')->assertOk()
            ->assertJsonPath('viewer', 'student')->assertJsonPath('data.0.trial_eligible', false)
            ->assertJsonPath('data.0.first_slot.starts_at', '2026-12-14T10:30:00.000000Z');
    }

    public function test_ratings_use_real_reviews_and_independent_minor_students_can_browse(): void
    {
        $teacher = $this->teacher([], ['offers_free_trial' => true]);
        [, $lesson] = $this->offer($teacher, 'موضوع تقييم');
        $newTeacher = $this->teacher();
        $this->offer($newTeacher, 'موضوع آخر');
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => now()->subYears(15)]);
        $booking = DB::table('bookings')->insertGetId([
            'lesson_id' => $lesson, 'student_id' => $student->id, 'booked_by_id' => $student->id,
            'starts_at' => now()->subHours(2), 'ends_at' => now()->subMinutes(90),
            'price_credits' => 5, 'status' => 'completed', 'meeting_url' => 'https://example.test/private',
        ]);
        DB::table('reviews')->insert(['booking_id' => $booking, 'reviewer_id' => $student->id,
            'teacher_id' => $teacher->id, 'rating' => 4, 'comment' => 'تعليق خاص بالفحص']);

        $this->actingAs($student, 'web')->getJson('/api/teacher-discovery?rating=4&sort=rating')->assertOk()
            ->assertJsonPath('viewer', 'student')->assertJsonPath('total', 1)->assertJsonPath('data.0.rating', 4)
            ->assertJsonPath('data.0.reviews', 1)->assertJsonPath('data.0.trial_eligible', true)
            ->assertJsonMissingPath('data.0.meeting_url')->assertJsonMissingPath('data.0.reviewer_id');
        $this->getJson('/api/teacher-discovery?sort=reviews')->assertOk()
            ->assertJsonPath('data.0.id', $teacher->id)->assertJsonPath('data.1.rating', null);
        $adult = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
        $this->actingAs($adult, 'web')->getJson('/api/teacher-discovery?trial=1')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.trial_eligible', true);
    }

    public function test_profile_selection_uses_exact_offering_and_does_not_write(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00', 'UTC'));
        $teacher = $this->teacher([], ['offers_free_trial' => true]);
        [, $short] = $this->offer($teacher, 'درس قصير', 30, 5);
        [, $long] = $this->offer($teacher, 'درس متقدم', 60, 9, 'متقدم');
        [, $pending] = $this->offer($teacher, 'درس مخفي', 30, 2, 'تأسيسي', 'pending');
        [, $foreign] = $this->offer($this->teacher(), 'درس خارجي');
        $teacher->teacherAvailabilities()->create(['day_of_week' => 1, 'start_time' => '13:00:00',
            'end_time' => '13:45:00', 'is_available' => true]);
        $url = '/api/teacher-discovery/'.$teacher->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.trial_offer.id', $short)->assertJsonPath('data.starting_offer.id', $short);
        $this->getJson($url.'/lessons?'.http_build_query(['level' => 'متقدم']))->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $long)->assertJsonPath('data.0.level', 'متقدم');
        $this->getJson($url.'/lessons/'.$foreign.'/slots?week=2026-12-14')->assertNotFound();
        $this->getJson($url.'/lessons/'.$pending.'/slots?week=2026-12-14')->assertNotFound();
        $this->getJson($url.'/lessons/'.$short.'/slots?week=2027-01-14')->assertUnprocessable();
        $this->getJson($url.'/lessons/'.$long.'/slots?week=2026-12-14')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'/lessons/'.$short.'/slots?week=2026-12-14')->assertOk()
            ->assertJsonPath('data.0.starts_at', '2026-12-14T10:00:00.000000Z');
        $check = $url.'/lessons/'.$short.'/eligibility?starts_at=2026-12-14T10:00:00.000Z';
        $this->getJson($check)->assertOk()->assertJsonPath('data.status', 'guest');
        $adult = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
        $this->actingAs($adult, 'web')->getJson($check)->assertOk()->assertJsonPath('data.status', 'no_subscription');
        $this->getJson($check.'&trial=1')->assertOk()->assertJsonPath('data.status', 'ready');
        $this->getJson(str_replace('10:00:00', '10:01:00', $check))->assertOk()->assertJsonPath('data.status', 'slot_unavailable');
        $this->getJson(str_replace('10:00:00', '09:45:00', $check))->assertOk()->assertJsonPath('data.status', 'slot_unavailable');
        $plan = DB::table('subscription_plans')->insertGetId(['name' => 'خطة اختبار', 'price_jod' => 20, 'credits' => 10]);
        $subscription = DB::table('subscriptions')->insertGetId([
            'owner_id' => $adult->id, 'plan_id' => $plan, 'credits_total' => 10, 'credits_reserved' => 6,
            'starts_at' => now()->subDay(), 'expires_at' => now()->addDay(),
        ]);
        $this->getJson($check)->assertOk()->assertJsonPath('data.status', 'insufficient_credits');
        DB::table('subscriptions')->where('id', $subscription)->update(['credits_reserved' => 4]);
        $this->getJson($check)->assertOk()->assertJsonPath('data.status', 'ready');
        $minor = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2012-01-01']);
        $this->actingAs($minor, 'web')->getJson($check)->assertOk()->assertJsonPath('data.status', 'no_subscription');
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 4, 'credits_used' => 0]);
    }

    public function test_profile_reviews_paginate_and_hide_minors_and_contact_details(): void
    {
        $teacher = $this->teacher();
        [, $lesson] = $this->offer($teacher, 'درس مراجعة');
        foreach (range(1, 4) as $index) {
            $student = User::factory()->create(['role' => 'student', 'date_of_birth' => $index === 4 ? now()->subYears(13) : '1990-01-01']);
            $booking = DB::table('bookings')->insertGetId([
                'lesson_id' => $lesson, 'student_id' => $student->id, 'booked_by_id' => $student->id,
                'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2), 'price_credits' => 5, 'status' => 'completed',
            ]);
            DB::table('reviews')->insert(['booking_id' => $booking, 'reviewer_id' => $student->id,
                'teacher_id' => $teacher->id, 'rating' => $index,
                'comment' => 'Great lesson! hidden@example.test '.$student->first_name.' '.$student->last_name, 'created_at' => now()]);
        }
        $url = '/api/teacher-discovery/'.$teacher->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.review_count', 4)->assertJsonPath('data.rating', 2.5)
            ->assertJsonPath('data.distribution', [1, 1, 1, 1, 0])->assertJsonPath('data.completed_lessons', 4);
        $this->getJson($url.'/reviews')->assertOk()->assertJsonPath('total', 4)->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.comment', null)->assertJsonPath('data.1.comment', 'Great lesson! … …')
            ->assertJsonMissingPath('data.0.reviewer_id')->assertJsonMissingPath('data.0.booking_id');
        $this->getJson($url.'/reviews?page=2')->assertOk()->assertJsonCount(1, 'data');
    }
}
