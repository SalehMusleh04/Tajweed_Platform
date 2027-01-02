<?php

namespace Tests\Feature;

use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MessagingConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $name = config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || ! preg_match('/^tajweed_booking_race_[a-f0-9]{12}$/', $name)) {
            $this->markTestSkipped('Requires the isolated MariaDB race database.');
        }
    }

    public function test_duplicate_submission_is_rate_limited_and_persisted_once(): void
    {
        [$student, $teacher] = $this->pair();
        $script = <<<'PHP'
            require 'vendor/autoload.php'; $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $app['auth']->guard('web')->setUser(App\Models\User::findOrFail((int) $argv[1]));
            while (!file_exists($argv[3])) { usleep(1000); }
            $request = Illuminate\Http\Request::create('/api/messages/'.$argv[2], 'POST', [], [], [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{"body":"Concurrent hello"}');
            echo $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request)->getStatusCode();
        PHP;
        $go = storage_path('framework/testing/message-race-'.bin2hex(random_bytes(6)));
        $workers = [1, 2];
        $processes = array_map(fn () => new Process([PHP_BINARY, '-r', $script, (string) $student->id, (string) $teacher->id, $go], base_path(), timeout: 20), $workers);
        foreach ($processes as $process) $process->start();
        file_put_contents($go, 'go');
        $results = [];
        foreach ($processes as $process) { $process->wait(); $this->assertTrue($process->isSuccessful(), $process->getErrorOutput()); $results[] = (int) trim($process->getOutput()); }
        @unlink($go);
        sort($results);
        $this->assertSame([201, 429], $results);
        $this->assertSame(1, $student->sentMessages()->where('receiver_id', $teacher->id)->count());
        $this->assertSame(1, $teacher->notifications()->where('type', 'message.received')->count());
    }

    public function test_daily_conversation_limit_remains_ten(): void
    {
        [$student] = $this->pair();
        $this->actingAs($student);
        for ($i = 0; $i < 11; $i++) {
            $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01']);
            TeacherProfile::forceCreate(['user_id' => $teacher->id, 'approval_status' => 'approved']);
            $response = $this->postJson("/api/messages/{$teacher->id}", ['body' => "Conversation {$i}"]);
            $i < 10 ? $response->assertCreated() : $response->assertTooManyRequests();
        }
        $this->assertSame(10, $student->sentMessages()->count());
    }

    public function test_blocking_prevents_the_other_side_from_sending(): void
    {
        [$student, $teacher] = $this->pair();
        $this->actingAs($student)->postJson("/api/messages/{$teacher->id}", ['body' => 'Start'])->assertCreated();
        $this->postJson("/api/messages/{$teacher->id}/block")->assertOk();
        $this->actingAs($teacher)->postJson("/api/messages/{$student->id}", ['body' => 'Blocked'])->assertForbidden();
    }

    public function test_notification_belongs_only_to_the_receiver(): void
    {
        [$student, $teacher] = $this->pair();
        $this->actingAs($student)->postJson("/api/messages/{$teacher->id}", ['body' => 'Owned notice'])->assertCreated();
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $teacher->id, 'type' => 'message.received']);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $student->id, 'type' => 'message.received']);
    }

    private function pair(): array
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active', 'date_of_birth' => '1990-01-01', 'email_verified_at' => now()]);
        $teacher = User::factory()->create(['role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01', 'email_verified_at' => now()]);
        TeacherProfile::forceCreate(['user_id' => $teacher->id, 'approval_status' => 'approved']);
        return [$student, $teacher];
    }
}
