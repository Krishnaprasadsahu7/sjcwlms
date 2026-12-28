<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Question;
use App\Services\Quiz\QuestionRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class QuestionRequest extends FormRequest
{
    public function course(): Course
    {
        $question = $this->route('question');

        if ($question instanceof Question) {
            return $question->course;
        }
        $lesson = $this->route('lesson');

        return $lesson instanceof Lesson ? $lesson->course : $this->route('course');
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->course());
    }

    public function rules(): array
    {
        return QuestionRules::rules();
    }

    public function messages(): array
    {
        return QuestionRules::messages();
    }

    public function attributes(): array
    {
        return QuestionRules::attributes();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => QuestionRules::after($validator, $this->all())];
    }
}
