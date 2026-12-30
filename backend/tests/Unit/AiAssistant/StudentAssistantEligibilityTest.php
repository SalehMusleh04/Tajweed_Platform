<?php

namespace Tests\Unit\AiAssistant;

use App\Models\User;
use App\Services\AiAssistant\StudentAssistantEligibility;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentAssistantEligibilityTest extends TestCase
{
    public function test_twelve_completed_years_are_required_using_amman_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 00:10:00', 'Asia/Amman'));
        try {
            $eligibility = app(StudentAssistantEligibility::class);
            $make = static function (array $attributes): User {
                $user = new User;
                $user->setRawAttributes($attributes + ['email' => 'student@example.test', 'password' => 'hash']);

                return $user;
            };
            $this->assertFalse($eligibility->allows($make(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2014-12-27'])));
            $this->assertTrue($eligibility->allows($make(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2014-12-26'])));
            $this->assertTrue($eligibility->allows($make(['role' => 'student', 'status' => 'active', 'date_of_birth' => '2014-12-25'])));
            $this->assertFalse($eligibility->allows($make(['role' => 'student', 'status' => 'active', 'date_of_birth' => null])));
            $this->assertFalse($eligibility->allows($make(['role' => 'student', 'status' => 'active', 'date_of_birth' => 'not-a-date'])));
            $this->assertFalse($eligibility->allows($make(['role' => 'teacher', 'status' => 'active', 'date_of_birth' => '1990-01-01'])));
            $this->assertFalse($eligibility->allows($make(['role' => 'student', 'status' => 'inactive', 'date_of_birth' => '1990-01-01'])));
        } finally {
            Carbon::setTestNow();
        }
    }
}
