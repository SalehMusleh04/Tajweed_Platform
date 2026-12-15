<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    public static function managementRaces(): array
    {
        return [
            'duplicate cancellation' => ['cancel', 'cancel'],
            'two changes to the same original appointment' => ['reschedule', 'reschedule'],
            'cancellation versus rescheduling' => ['cancel', 'reschedule'],
        ];
    }

    #[DataProvider('managementRaces')]
    public function test_concurrent_student_booking_changes_preserve_one_outcome(string $first, string $second): void
    {
        $name = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || !preg_match('/^tajweed_booking_race_[a-f0-9]{12}$/', $name)) {
            $this->markTestSkipped('Requires a prepared isolated MariaDB race database.');
        }
        $student = $this->student();
        $teacher = $this->teacher();
        $start = CarbonImmutable::tomorrow('Asia/Amman')->setTime(14, 0)->utc();
        $offer = $this->offer($teacher, $start->setTimezone('Asia/Amman'));
        $plan = DB::table('subscription_plans')->insertGetId(['name' => (string) Str::uuid(), 'price_jod' => 10, 'credits' => 10]);
        $subscription = $this->subscription($plan, $student, 10);
        DB::table('subscriptions')->where('id', $subscription)->update(['credits_reserved' => 5]);
        $booking = DB::table('bookings')->insertGetId(['student_id' => $student->id, 'booked_by_id' => $student->id,
            'lesson_id' => $offer, 'subscription_id' => $subscription, 'starts_at' => $start, 'ends_at' => $start->addMinutes(30),
            'status' => 'confirmed', 'price_credits' => 5, 'meeting_url' => 'https://example.test/previous']);
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $app['auth']->guard('web')->setUser(App\Models\User::findOrFail((int) $argv[1]));
            $request = Illuminate\Http\Request::create('/api/student/bookings/'.$argv[2].'/'.$argv[3], 'PATCH', [], [], [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], base64_decode($argv[4], true));
            fwrite(STDOUT, "ready\n");
            fflush(STDOUT);
            echo $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request)->getStatusCode();
            PHP;
        $workers = [];
        foreach ([$first, $second] as $index => $action) {
            $payload = ['expected_start' => $start->toISOString()] + ($action === 'cancel'
                ? ['reason' => 'test race', 'expected_penalty' => '0.00']
                : ['starts_at' => $start->addHours($index + 1)->toISOString()]);
            $workers[] = new Process([PHP_BINARY, '-r', $script, (string) $student->id, (string) $booking, $action,
                base64_encode(json_encode($payload, JSON_THROW_ON_ERROR))], base_path(), timeout: 20);
        }

        DB::beginTransaction();
        try {
            User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            foreach ($workers as $worker) $worker->start();
            foreach ($workers as $worker) $this->assertTrue($worker->waitUntil(fn ($stream, $chunk) => str_contains($chunk, 'ready')));
        } finally {
            DB::rollBack();
        }
        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $results[] = (int) trim(str_replace('ready', '', $worker->getOutput()));
        }
        sort($results);
        $this->assertSame([200, 409], $results);
        $record = \App\Models\Booking::findOrFail($booking);
        if ($record->status === 'cancelled') {
            $this->assertTrue($start->eq($record->starts_at));
            $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 0, 'credits_used' => 0]);
        } else {
            $this->assertSame('reserved', $record->status);
            $this->assertContains($record->starts_at->toISOString(), [$start->addHour()->toISOString(), $start->addHours(2)->toISOString()]);
            $this->assertNull($record->meeting_url);
            $this->assertDatabaseHas('subscriptions', ['id' => $subscription, 'credits_reserved' => 5, 'credits_used' => 0]);
        }
    }

    public function test_concurrent_reviews_persist_one_review_and_one_notification(): void
    {
        $name = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || !preg_match('/^tajweed_booking_race_[a-f0-9]{12}$/', $name)) {
            $this->markTestSkipped('Requires a prepared isolated MariaDB race database.');
        }
        $student = $this->student();
        $teacher = $this->teacher();
        $starts = CarbonImmutable::yesterday('Asia/Amman')->setTime(14, 0);
        $offer = $this->offer($teacher, $starts);
        $booking = DB::table('bookings')->insertGetId(['student_id' => $student->id, 'booked_by_id' => $student->id,
            'lesson_id' => $offer, 'starts_at' => $starts->utc(), 'ends_at' => $starts->addMinutes(30)->utc(),
            'status' => 'completed', 'completed_at' => now(), 'price_credits' => 0, 'is_trial' => true]);
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $app['auth']->guard('web')->setUser(App\Models\User::findOrFail((int) $argv[1]));
            $request = Illuminate\Http\Request::create('/api/account/students/'.$argv[1].'/bookings/'.$argv[2].'/review',
                'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{"rating":5}');
            fwrite(STDOUT, "ready\n");
            fflush(STDOUT);
            echo $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request)->getStatusCode();
            PHP;
        $workers = array_map(fn () => new Process([PHP_BINARY, '-r', $script, (string) $student->id, (string) $booking],
            base_path(), timeout: 20), [1, 2]);

        DB::beginTransaction();
        try {
            User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            foreach ($workers as $worker) $worker->start();
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($stream, $chunk) => str_contains($chunk, 'ready')));
            }
        } finally {
            DB::rollBack();
        }
        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $results[] = (int) trim(str_replace('ready', '', $worker->getOutput()));
        }
        sort($results);
        $this->assertSame([201, 409], $results);
        $this->assertSame(1, DB::table('reviews')->where('booking_id', $booking)->count());
        $this->assertSame(1, $teacher->notifications()->where('type', 'review.created')->count());
    }

    public static function scenarios(): array
    {
        return [
            'teacher cannot be double booked' => [true, false, true],
            'student cannot be double booked' => [false, true, true],
            'student cannot overspend credits' => [false, true, false],
            'duplicate paid confirmation returns its receipt' => [true, true, true, true],
            'duplicate trial confirmation returns its receipt' => [true, true, true, true, true],
            'student cannot start parallel trials at different times' => [false, true, false, false, true],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_concurrent_existing_reservations(bool $sameTeacher, bool $sameStudent, bool $sameTime, bool $duplicate = false, bool $trial = false): void
    {
        $name = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || !preg_match('/^tajweed_booking_race_[a-f0-9]{12}$/', $name)) {
            $this->markTestSkipped('Requires a prepared isolated MariaDB race database.');
        }
        $receipts = Schema::hasColumn('bookings', 'paid_request_id');
        if (($trial || $duplicate) && !$receipts) $this->markTestSkipped('Requires receipt migration.');
        $teacher = $this->teacher();
        $secondTeacher = $sameTeacher ? $teacher : $this->teacher();
        $student = $this->student();
        $secondStudent = $sameStudent ? $student : $this->student();
        $plan = DB::table('subscription_plans')->insertGetId(['name' => (string) Str::uuid(), 'price_jod' => 10, 'credits' => 10]);
        $start = CarbonImmutable::tomorrow('Asia/Amman')->setTime(14, 0);
        $secondStart = $sameTime ? $start : $start->addHour();
        $offer = $this->offer($teacher, $start);
        $secondOffer = $sameTeacher ? $offer : $this->offer($secondTeacher, $secondStart);
        $subscription = $this->subscription($plan, $student, $sameTime ? 10 : 5);
        $secondSubscription = $sameStudent ? $subscription : $this->subscription($plan, $secondStudent, 10);
        $firstKey = (string) Str::uuid();
        $workers = [
            $this->worker($student, $teacher, $offer, $subscription, $start, $receipts ? $firstKey : null, $trial),
            $this->worker($secondStudent, $secondTeacher, $secondOffer, $secondSubscription, $secondStart,
                $receipts ? ($duplicate ? $firstKey : (string) Str::uuid()) : null, $trial),
        ];

        // Hold the common lock until both independent PHP processes reach the service.
        DB::beginTransaction();
        try {
            User::whereKey($sameTeacher ? $teacher->id : $student->id)->lockForUpdate()->firstOrFail();
            foreach ($workers as $worker) $worker->start();
            foreach ($workers as $worker) $this->assertTrue($worker->waitUntil(fn ($stream, $chunk) => str_contains($chunk, 'ready')));
        } finally {
            DB::rollBack();
        }

        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $results[] = json_decode(trim(str_replace('ready', '', $worker->getOutput())), true, flags: JSON_THROW_ON_ERROR);
        }
        $outcomes = array_column($results, 'status');
        sort($outcomes);
        $this->assertSame($duplicate ? [200, 201] : [201, 409], $outcomes);
        if ($duplicate) $this->assertSame($results[0]['id'], $results[1]['id']);
        $this->assertSame(1, DB::table('bookings')->whereIn('lesson_id', [$offer, $secondOffer])->count());
        $this->assertEquals($trial ? 0 : 5, DB::table('subscriptions')->whereIn('id', [$subscription, $secondSubscription])->sum('credits_reserved'));
        $this->assertEquals(0, DB::table('subscriptions')->whereIn('id', [$subscription, $secondSubscription])->sum('credits_used'));
    }

    public function test_paid_confirmation_returns_the_same_receipt_after_a_retry(): void
    {
        $name = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || !preg_match('/^tajweed_booking_race_[a-f0-9]{12}$/', $name)
            || !Schema::hasColumn('bookings', 'paid_request_id')) {
            $this->markTestSkipped('Requires explicit application of the pending migration in an isolated MariaDB race database.');
        }
        $student = $this->student();
        $teacher = $this->teacher();
        $start = CarbonImmutable::tomorrow('Asia/Amman')->setTime(14, 0);
        $offer = $this->offer($teacher, $start);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => (string) Str::uuid(), 'price_jod' => 10, 'credits' => 10]);
        $sub = $this->subscription($plan, $student, 10);
        $payload = ['teacher_id' => $teacher->id, 'lesson_id' => $offer, 'starts_at' => $start->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'subscription_id' => $sub, 'expected_price' => '5.00', 'expected_duration' => 30, 'request_id' => (string) Str::uuid()];
        $submit = fn ($data) => $this->withSession([])->postJson('/api/booking/confirm', $data, ['Origin' => 'http://localhost:5173']);
        $student->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($student, 'web');
        $submit($payload)->assertForbidden()->assertJsonPath('message', 'email_required');
        $this->withSession([])->postJson('/api/booking/trial/confirm',
            array_intersect_key($payload, array_flip(['teacher_id', 'lesson_id', 'starts_at', 'request_id'])),
            ['Origin' => 'http://localhost:5173'])->assertForbidden()->assertJsonPath('message', 'email_required');
        $this->assertSame(0, DB::table('bookings')->where('lesson_id', $offer)->count());
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 0, 'credits_used' => 0]);

        $student->markEmailAsVerified();
        $this->actingAs($student, 'web');
        $submit(array_replace($payload, ['expected_price' => '1.00']))->assertConflict()->assertJsonPath('message', 'offer_changed');
        $booking = $submit($payload)->assertCreated()->assertJsonPath('data.status', 'reserved')->json('data.id');
        $submit($payload)->assertOk()->assertJsonPath('data.id', $booking);
        $submit(array_replace($payload, ['expected_price' => '4.00']))->assertConflict()->assertJsonPath('message', 'request_mismatch');
        $this->assertSame(1, DB::table('bookings')->where('lesson_id', $offer)->count());
        $this->assertDatabaseHas('subscriptions', ['id' => $sub, 'credits_reserved' => 5, 'credits_used' => 0]);
    }

    private function teacher(): User
    {
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active']);
        $teacher->teacherProfile()->forceCreate(['approval_status' => 'approved', 'offers_free_trial' => true]);
        return $teacher;
    }

    public function test_concurrent_stripe_webhooks_activate_once_and_fund_a_paid_booking(): void
    {
        $name = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || !preg_match('/^tajweed_booking_race_[a-f0-9]{12}$/', $name)
            || !Schema::hasColumn('bookings', 'paid_request_id')) {
            $this->markTestSkipped('Requires an isolated MariaDB race database with booking receipts.');
        }
        $student = $this->student();
        $teacher = $this->teacher();
        $start = CarbonImmutable::tomorrow('Asia/Amman')->setTime(14, 0);
        $offer = $this->offer($teacher, $start);
        $plan = DB::table('subscription_plans')->insertGetId(['name' => (string) Str::uuid(), 'price_jod' => 10, 'credits' => 10]);
        $reference = 'stripe-checkout:'.Str::uuid();
        $session = 'cs_test_'.Str::random(24);
        $payment = DB::table('payments')->insertGetId(['payer_id' => $student->id, 'checkout_child_id' => $student->id,
            'plan_id' => $plan, 'amount' => 10, 'checkout_credits' => 10, 'checkout_months' => 1,
            'transaction_reference' => $reference, 'stripe_session_id' => $session]);
        $event = ['livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => $session, 'object' => 'checkout.session', 'mode' => 'payment', 'payment_status' => 'paid',
            'amount_total' => 10000, 'currency' => 'jod', 'metadata' => ['checkout_reference' => $reference],
        ]]];
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $secret = 'whsec_race_fixture';
            $app['config']->set('stripe_checkout.webhook_secret', $secret);
            $payload = base64_decode($argv[1], true);
            $time = time();
            $signature = hash_hmac('sha256', $time.'.'.$payload, $secret);
            $request = Illuminate\Http\Request::create('/api/stripe/checkout-webhook', 'POST', [], [], [],
                ['HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$signature", 'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json'], $payload);
            fwrite(STDOUT, "ready\n");
            fflush(STDOUT);
            echo $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request)->getStatusCode();
            PHP;
        $command = [PHP_BINARY, '-r', $script, base64_encode(json_encode($event, JSON_THROW_ON_ERROR))];
        $workers = [new Process($command, base_path(), timeout: 20), new Process($command, base_path(), timeout: 20)];
        DB::beginTransaction();
        try {
            User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            foreach ($workers as $worker) $worker->start();
            foreach ($workers as $worker) $this->assertTrue($worker->waitUntil(fn ($stream, $chunk) => str_contains($chunk, 'ready')));
        } finally {
            DB::rollBack();
        }
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('204', trim(str_replace('ready', '', $worker->getOutput())));
        }
        $subscription = $student->subscriptions()->sole();
        $this->assertEquals(10, $subscription->credits_available);
        $this->assertDatabaseHas('payments', ['id' => $payment, 'status' => 'succeeded', 'subscription_id' => $subscription->id]);
        $selection = ['teacher_id' => $teacher->id, 'lesson_id' => $offer, 'starts_at' => $start->utc()->format('Y-m-d\TH:i:s.v\Z')];
        $this->actingAs($student, 'web')->getJson('/api/booking/review?'.http_build_query($selection))->assertOk()
            ->assertJsonPath('data.credits.available', '10.00')->assertJsonPath('data.credits.subscription_id', $subscription->id);
        $this->withSession([])->postJson('/api/booking/confirm', $selection + ['subscription_id' => $subscription->id,
            'expected_price' => '5.00', 'expected_duration' => 30, 'request_id' => (string) Str::uuid()],
            ['Origin' => 'http://localhost:5173'])->assertCreated();
        $this->assertEquals(5, $subscription->fresh()->credits_available);
    }

    private function student(): User
    {
        return User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
    }

    private function offer(User $teacher, CarbonImmutable $date): int
    {
        $teacher->teacherAvailabilities()->create(['day_of_week' => $date->dayOfWeek, 'start_time' => '13:00:00', 'end_time' => '17:00:00']);
        $name = (string) Str::uuid();
        $topic = DB::table('topics')->insertGetId(['name' => $name, 'level' => 'تأسيسي']);
        $title = DB::table('curriculum_lessons')->insertGetId(['topic_id' => $topic, 'title' => $name]);
        return DB::table('lessons')->insertGetId(['teacher_id' => $teacher->id, 'topic_id' => $topic, 'curriculum_lesson_id' => $title,
            'title' => $name, 'description' => 'test', 'duration_minutes' => 30, 'price_credits' => 5, 'status' => 'approved']);
    }

    private function subscription(int $plan, User $student, int $credits): int
    {
        return DB::table('subscriptions')->insertGetId(['owner_id' => $student->id, 'plan_id' => $plan, 'credits_total' => $credits,
            'starts_at' => now()->subDay(), 'expires_at' => now()->addWeek()]);
    }

    private function worker(User $student, User $teacher, int $offer, int $subscription, CarbonImmutable $start, ?string $requestId, bool $trial): Process
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $student = App\Models\User::findOrFail((int) $argv[1]);
            $input = json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR);
            fwrite(STDOUT, "ready\n");
            fflush(STDOUT);
            if ($input['receipt']) {
                $trial = $input['trial'];
                $payload = ['teacher_id' => $input['teacher'], 'lesson_id' => (int) $argv[2],
                    'starts_at' => Carbon\CarbonImmutable::parse($argv[4])->utc()->format('Y-m-d\TH:i:s.v\Z'), 'request_id' => $input['receipt']];
                if (!$trial) $payload += ['subscription_id' => (int) $argv[3], 'expected_price' => '5.00', 'expected_duration' => 30];
                $app['auth']->guard('web')->setUser($student);
                $request = Illuminate\Http\Request::create('/api/booking/'.($trial ? 'trial/' : '').'confirm', 'POST', [], [], [],
                    ['HTTP_ORIGIN' => 'http://localhost:5173', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($payload));
                $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
                $body = json_decode($response->getContent(), true);
                echo json_encode(['status' => $response->getStatusCode(), 'id' => $body['data']['id'] ?? null, 'message' => $body['message'] ?? null]);
                return;
            }
            try {
                $app->make(App\Services\BookingService::class)->reserve($student, $student->id, (int) $argv[2],
                    Carbon\CarbonImmutable::parse($argv[4])->utc(), (int) $argv[3], false);
                echo json_encode(['status' => 201]);
            } catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
                echo json_encode(['status' => $error->getStatusCode()]);
            }
            PHP;

        return new Process([PHP_BINARY, '-r', $script, (string) $student->id, (string) $offer,
            (string) $subscription, $start->toIso8601String(),
            json_encode(['teacher' => $teacher->id, 'receipt' => $requestId, 'trial' => $trial], JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
    }
}
