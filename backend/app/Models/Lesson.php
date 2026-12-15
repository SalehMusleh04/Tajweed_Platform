<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    protected $fillable = [
        'topic_id',
        'curriculum_lesson_id',
        'title',
        'description',
        'duration_minutes',
        'price_credits',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price_credits' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'lesson_id');
    }

    public function curriculumLesson(): BelongsTo
    {
        return $this->belongsTo(CurriculumLesson::class);
    }

    public function scopeWithActiveCurriculum(Builder $query): Builder
    {
        return $query->whereRelation('curriculumLesson', 'is_active', true)
            ->whereRelation('topic', 'is_active', true);
    }
}
