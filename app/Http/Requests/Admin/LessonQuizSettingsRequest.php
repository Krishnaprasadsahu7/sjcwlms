<?php

namespace App\Http\Requests\Admin;

use App\Models\Lesson;

/** A lesson quiz takes the course quiz's settings, under the same form names and rules, saved to the lesson's quiz_* columns. */
class LessonQuizSettingsRequest extends QuizSettingsRequest
{
    public function authorize(): bool
    {
        $lesson = $this->route('lesson');

        return $lesson instanceof Lesson && $this->user()->can('update', $lesson->course);
    }

    /** @return array<string, mixed> the lesson columns to save */
    public function settings(): array
    {
        return collect(parent::settings())->mapWithKeys(fn ($value, $key) => ["quiz_{$key}" => $value])->all();
    }
}
