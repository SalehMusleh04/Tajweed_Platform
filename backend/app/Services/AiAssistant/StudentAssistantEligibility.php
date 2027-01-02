<?php

namespace App\Services\AiAssistant;

use App\Models\User;
use Carbon\CarbonImmutable;

final class StudentAssistantEligibility
{
    public function allows(?User $user): bool
    {
        if ($user === null || $user->role !== 'student' || $user->status !== 'active' || $user->trashed()
            || ! $user->hasIndependentCredentials()) {
            return false;
        }
        $age = (int) config('account_eligibility.minimum_independent_age', 12);
        $timezone = config('account_eligibility.timezone', 'Asia/Amman');
        $rawBirthDate = $user->getRawOriginal('date_of_birth') ?? $user->getAttributes()['date_of_birth'] ?? null;
        if (! is_string($rawBirthDate) || ! preg_match('/\A\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?\z/', $rawBirthDate)) {
            return false;
        }
        try {
            $rawDate = substr($rawBirthDate, 0, 10);
            $birthDate = CarbonImmutable::createFromFormat('!Y-m-d', $rawDate, $timezone);
        } catch (\Throwable) {
            return false;
        }
        if ($birthDate === false || $birthDate->format('Y-m-d') !== $rawDate) {
            return false;
        }

        return $birthDate->addYearsNoOverflow($age)->toDateString()
            <= now($timezone)->toDateString();
    }
}
