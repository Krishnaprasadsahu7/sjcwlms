<?php

namespace App\Models;

use App\Enums\ShowAnswers;
use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory;

    protected $fillable = [
        'course_id',
        'position',
        'title',
        'is_preview',
        'youtube_video_id',
        'video_title',
        'video_thumbnail',
        'video_duration_seconds',
        'video_status',
        'video_checked_at',
        'notes_text',
        'notes_pdf_path',
        'quiz_pass_percent',
        'quiz_questions_per_attempt',
        'quiz_shuffle',
        'quiz_time_limit_minutes',
        'quiz_max_attempts',
        'quiz_cooldown_hours',
        'quiz_show_answers',
        'quiz_gates_next',
        'quiz_required_for_certificate',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_preview' => 'boolean',
            'video_duration_seconds' => 'integer',
            'video_checked_at' => 'datetime',
            'quiz_pass_percent' => 'integer',
            'quiz_questions_per_attempt' => 'integer',
            'quiz_shuffle' => 'boolean',
            'quiz_time_limit_minutes' => 'integer',
            'quiz_max_attempts' => 'integer',
            'quiz_cooldown_hours' => 'integer',
            'quiz_show_answers' => ShowAnswers::class,
            'quiz_gates_next' => 'boolean',
            'quiz_required_for_certificate' => 'boolean',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /** The lesson quiz's questions. */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    /** A lesson has a quiz when it has at least one question that is not deleted. */
    public function hasQuiz(): bool
    {
        return $this->questions()->exists();
    }

    /** Lessons whose YouTube video was last found private or missing by the daily re-check. */
    public function scopeVideoUnavailable(Builder $query): Builder
    {
        return $query->whereNotNull('youtube_video_id')
            ->where('youtube_video_id', '!=', '')
            ->where('video_status', 'unavailable');
    }

    /** Whether visitors who are not logged in may play this lesson. Notes are never public. */
    public function isPublicPreview(): bool
    {
        return $this->is_preview && $this->hasVideo();
    }

    public function isVideoUnavailable(): bool
    {
        return $this->hasVideo() && $this->video_status === 'unavailable';
    }

    public function hasVideo(): bool
    {
        return filled($this->youtube_video_id);
    }

    public function notesHtml(): ?string
    {
        if (blank($this->notes_text)) {
            return null;
        }

        return Str::markdown($this->notes_text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
