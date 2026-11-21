<?php

namespace App\Models;

use Database\Factories\LessonFactory;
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
        'youtube_video_id',
        'video_title',
        'video_thumbnail',
        'video_duration_seconds',
        'video_status',
        'notes_text',
        'notes_pdf_path',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'video_duration_seconds' => 'integer',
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
