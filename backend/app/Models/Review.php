<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $fillable = [
        'rating',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function scopePubliclyEligible(Builder $query): Builder
    {
        return $query->whereBetween('reviews.rating', [1, 5])->whereHas('booking', fn ($booking) =>
            $booking->where('status', 'completed')->whereHas('lesson', fn ($lesson) =>
                $lesson->whereColumn('lessons.teacher_id', 'reviews.teacher_id')));
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
