<?php

namespace App\Models;

use App\Enums\QuestionType;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'course_id',
        'lesson_id',
        'type',
        'text',
        'allow_multiple',
        'numeric_tolerance',
        'marks',
        'explanation',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'allow_multiple' => 'boolean',
            'marks' => 'integer',
            'position' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Null for a course quiz question. */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position');
    }

    public function blankAnswers(): HasMany
    {
        return $this->hasMany(QuestionBlankAnswer::class)->orderBy('blank_index')->orderBy('id');
    }

    public function blankCount(): int
    {
        return (int) preg_match_all('/_{3,}/', $this->text);
    }

    /** The frozen copy of this question stored on a quiz attempt. */
    public function toSnapshot(): array
    {
        $blanks = [];
        foreach ($this->blankAnswers as $answer) {
            $blanks[$answer->blank_index][] = $answer->answer_text;
        }
        ksort($blanks);

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'text' => $this->text,
            'marks' => (int) $this->marks,
            'allow_multiple' => (bool) $this->allow_multiple,
            'numeric_tolerance' => $this->numeric_tolerance === null ? null : (float) $this->numeric_tolerance,
            'explanation' => $this->explanation,
            'options' => $this->options->map(fn (QuestionOption $o) => [
                'id' => $o->id,
                'text' => $o->text,
                'correct' => (bool) $o->is_correct,
            ])->values()->all(),
            'blanks' => array_values($blanks),
        ];
    }
}
