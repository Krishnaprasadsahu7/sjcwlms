<?php

namespace App\Models;

use Database\Factories\QuizAnswerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAnswer extends Model
{
    /** @use HasFactory<QuizAnswerFactory> */
    use HasFactory;

    protected $fillable = [
        'quiz_attempt_id',
        'question_id',
        'selected_option_ids',
        'text_answers',
        'is_correct',
        'marks_awarded',
        'regraded_at',
    ];

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'text_answers' => 'array',
            'is_correct' => 'boolean',
            'marks_awarded' => 'integer',
            'regraded_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class, 'quiz_attempt_id');
    }
}
