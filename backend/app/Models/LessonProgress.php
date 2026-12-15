<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonProgress extends Model
{
    protected $table = 'lesson_progress';

    protected $fillable = ['understanding_level', 'mastery_status', 'teacher_notes', 'recommendations'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
