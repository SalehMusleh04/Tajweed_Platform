<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    public const REPORTING_TIMEZONE = 'Asia/Amman';
    public const UPCOMING_STATUSES = ['reserved', 'confirmed'];

    protected $hidden = ['teacher_feedback', 'paid_request_id', 'paid_request_fingerprint'];

    public function scopeForTeacher(Builder $query, int $teacherId): Builder
    {
        return $query->whereHas('lesson', fn (Builder $lesson) => $lesson->where('teacher_id', $teacherId));
    }

    public function scopeStartingBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('starts_at', '>=', $start->avoidMutation()->utc())
            ->where('starts_at', '<', $end->avoidMutation()->utc());
    }

    public function studentMeetingUrl(): ?string
    {
        return $this->status === 'confirmed' && $this->ends_at->isFuture()
            && $this->starts_at->lte(now()->addMinutes(10))
            && preg_match('~^https://~i', (string) $this->meeting_url) ? $this->meeting_url : null;
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'price_credits' => 'decimal:2',
            'is_trial' => 'boolean',
            'teacher_confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_penalty_credits' => 'decimal:2',
        ];
    }

    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'lesson_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'booking_id');
    }

    public function lessonProgress(): HasOne
    {
        return $this->hasOne(LessonProgress::class);
    }
}
