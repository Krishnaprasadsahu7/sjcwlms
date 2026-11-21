<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\QuizAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    /** @use HasFactory<QuizAttemptFactory> */
    use HasFactory;

    protected $fillable = [
        'enrollment_id',
        'started_at',
        'expires_at',
        'submitted_at',
        'pass_percent',
        'questions_snapshot',
        'marks_obtained',
        'marks_total',
        'percent',
        'passed',
    ];

    protected function casts(): array
    {
        return [
            'questions_snapshot' => 'array',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'pass_percent' => 'integer',
            'marks_obtained' => 'integer',
            'marks_total' => 'integer',
            'percent' => 'integer',
            'passed' => 'boolean',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }

    public function isOpen(): bool
    {
        return $this->submitted_at === null;
    }

    public function isExpired(CarbonInterface $now): bool
    {
        return $this->expires_at !== null && $now->greaterThan($this->expires_at);
    }
}
