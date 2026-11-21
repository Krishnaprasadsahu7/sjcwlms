<?php

namespace App\Http\Requests\Admin;

use App\Enums\QuestionType;
use App\Models\Course;
use App\Models\Question;
use App\Support\AnswerMatcher;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuestionRequest extends FormRequest
{
    public const MAX_BLANKS = 10;

    public function course(): Course
    {
        $question = $this->route('question');

        return $question instanceof Question ? $question->course : $this->route('course');
    }

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->course());
    }

    /** Fields of the other types are excluded, so the hidden parts of the form never cause errors. */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(QuestionType::class)],
            'text' => ['required', 'string', 'max:2000'],
            'marks' => ['required', 'integer', 'between:1,100'],
            'explanation' => ['nullable', 'string', 'max:5000'],

            'allow_multiple' => ['exclude_unless:type,mcq', 'nullable', 'boolean'],
            'options' => ['exclude_unless:type,mcq', 'required', 'array', 'min:2', 'max:6'],
            'options.*' => ['exclude_unless:type,mcq', 'array'],
            'options.*.text' => ['exclude_unless:type,mcq', 'required', 'string', 'max:500'],
            'options.*.correct' => ['exclude_unless:type,mcq', 'nullable', 'boolean'],

            'correct' => ['exclude_unless:type,true_false', 'required', 'in:true,false'],

            'blanks' => ['exclude_unless:type,fill_blank', 'nullable', 'array'],
            'blanks.*' => ['exclude_unless:type,fill_blank', 'nullable', 'string', 'max:5000'],
            'numeric_tolerance' => ['exclude_unless:type,fill_blank', 'nullable', 'numeric', 'min:0', 'max:999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'options.min' => 'Add at least 2 options.',
            'options.max' => 'A question can have at most 6 options.',
            'options.required' => 'Add at least 2 options.',
            'options.*.text.required' => 'Fill in every option, or remove the empty ones.',
            'correct.required' => 'Choose whether the statement is true or false.',
            'correct.in' => 'Choose whether the statement is true or false.',
        ];
    }

    public function attributes(): array
    {
        return ['text' => 'question', 'numeric_tolerance' => 'tolerance', 'options.*.text' => 'option'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $errors = $validator->errors();
            $type = QuestionType::tryFrom((string) $this->input('type'));

            if ($type === QuestionType::Mcq && ! $errors->has('options') && is_array($this->input('options'))) {
                $correct = collect($this->input('options'))->filter(fn ($o) => is_array($o) && filter_var($o['correct'] ?? false, FILTER_VALIDATE_BOOLEAN))->count();
                if ($this->boolean('allow_multiple')) {
                    if ($correct < 1) {
                        $errors->add('options', 'Tick at least one correct option.');
                    }
                } elseif ($correct !== 1) {
                    $errors->add('options', 'Tick exactly one correct option, or allow more than one correct answer.');
                }
            }

            if ($type === QuestionType::FillBlank && ! $errors->has('text') && ! $errors->has('blanks')) {
                $count = (int) preg_match_all('/_{3,}/', (string) $this->input('text'));
                if ($count < 1) {
                    $errors->add('text', 'Type ___ (three underscores) where each blank goes.');

                    return;
                }
                if ($count > self::MAX_BLANKS) {
                    $errors->add('text', 'A question can have at most '.self::MAX_BLANKS.' blanks.');

                    return;
                }
                $blanks = $this->input('blanks');
                $blanks = is_array($blanks) ? array_values($blanks) : [];
                if (count($blanks) !== $count) {
                    $errors->add('blanks', "Give accepted answers for each of the {$count} blanks.");

                    return;
                }
                foreach ($blanks as $i => $raw) {
                    $answers = self::acceptedAnswers(is_string($raw) ? $raw : null);
                    $n = $i + 1;
                    if ($answers === []) {
                        $errors->add("blanks.$i", "Blank $n needs at least one accepted answer.");
                    } elseif (collect($answers)->contains(fn ($a) => mb_strlen($a) > 255)) {
                        $errors->add("blanks.$i", "Each accepted answer for blank $n must be 255 characters or fewer.");
                    }
                }
            }
        }];
    }

    /**
     * One accepted answer per line: trimmed, empty lines dropped, and lines that match
     * the same way (AnswerMatcher::normalize) kept once.
     *
     * @return list<string>
     */
    public static function acceptedAnswers(?string $raw): array
    {
        $seen = [];
        $answers = [];
        foreach (preg_split('/\R/u', (string) $raw) ?: [] as $line) {
            $line = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $line) ?? trim($line);
            $key = AnswerMatcher::normalize($line);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $answers[] = $line;
        }

        return $answers;
    }
}
