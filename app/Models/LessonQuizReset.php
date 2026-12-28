<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A per-student, per-lesson cutoff: earlier attempts on that lesson quiz are history and no longer count. */
class LessonQuizReset extends Model
{
    protected $fillable = [
        'enrollment_id',
        'lesson_id',
        'reset_at',
        'reset_by',
    ];

    protected function casts(): array
    {
        return ['reset_at' => 'datetime'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
