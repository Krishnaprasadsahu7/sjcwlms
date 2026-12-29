<?php

namespace App\Models;

use Database\Factories\CertificateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An issued certificate. Its data_snapshot and stored PDF are frozen at issue; only
 * revoked_at, revoke_reason and replaced_by_id are set later.
 */
class Certificate extends Model
{
    /** @use HasFactory<CertificateFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'department_id',
        'template_version_id',
        'enrollment_id',
        'quiz_attempt_id',
        'number',
        'verify_code',
        'data_snapshot',
        'pdf_path',
        'issued_at',
        'revoked_at',
        'revoke_reason',
        'replaced_by_id',
    ];

    protected function casts(): array
    {
        return [
            'data_snapshot' => 'array',
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplateVersion::class, 'template_version_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** The passing final quiz attempt of record; null when the course was completed without a final quiz. */
    public function quizAttempt(): BelongsTo
    {
        return $this->belongsTo(QuizAttempt::class);
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /** Certificates that have not been revoked. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('revoked_at'));
    }
}
