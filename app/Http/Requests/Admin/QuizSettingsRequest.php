<?php

namespace App\Http\Requests\Admin;

use App\Enums\ShowAnswers;
use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuizSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && $this->user()->can('update', $course);
    }

    /** Empty inputs arrive as null (ConvertEmptyStringsToNull), which means "use the default". */
    public function rules(): array
    {
        return [
            'pass_percent' => ['nullable', 'integer', 'between:1,100'],
            'questions_per_attempt' => ['nullable', 'integer', 'between:1,1000'],
            'shuffle' => ['nullable', 'boolean'],
            'time_limit_minutes' => ['nullable', 'integer', 'between:1,600'],
            'max_attempts' => ['nullable', 'integer', 'between:1,100'],
            'cooldown_hours' => ['nullable', 'integer', 'between:1,720'],
            'show_answers' => ['required', Rule::enum(ShowAnswers::class)],
        ];
    }

    public function attributes(): array
    {
        return [
            'pass_percent' => 'pass mark',
            'questions_per_attempt' => 'questions per attempt',
            'time_limit_minutes' => 'time limit',
            'max_attempts' => 'maximum attempts',
            'cooldown_hours' => 'cooldown',
            'show_answers' => 'show correct answers',
        ];
    }

    /** @return array<string, mixed> the course columns to save */
    public function settings(): array
    {
        $int = fn (string $key) => $this->validated($key) === null ? null : (int) $this->validated($key);

        return [
            'pass_percent' => $int('pass_percent'),
            'questions_per_attempt' => $int('questions_per_attempt'),
            'shuffle' => $this->boolean('shuffle'),
            'time_limit_minutes' => $int('time_limit_minutes'),
            'max_attempts' => $int('max_attempts'),
            'cooldown_hours' => $int('cooldown_hours'),
            'show_answers' => ShowAnswers::from($this->validated('show_answers')),
        ];
    }
}
