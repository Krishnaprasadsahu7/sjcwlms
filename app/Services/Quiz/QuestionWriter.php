<?php

namespace App\Services\Quiz;

use App\Enums\QuestionType;
use App\Models\Question;

class QuestionWriter
{
    /**
     * Fills and saves the question, replacing its options and accepted answers. Call inside a transaction.
     *
     * @param  array<string, mixed>  $data  validated against QuestionRules
     */
    public function save(Question $question, array $data): void
    {
        $type = QuestionType::from($data['type']);
        $question->type = $type;
        $question->text = $data['text'];
        $question->marks = (int) $data['marks'];
        $question->explanation = $data['explanation'] ?? null;
        $question->allow_multiple = $type === QuestionType::Mcq && filter_var($data['allow_multiple'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $tolerance = $type === QuestionType::FillBlank ? ($data['numeric_tolerance'] ?? null) : null;
        $question->numeric_tolerance = $tolerance === null ? null : (float) $tolerance;
        $question->save();

        $question->options()->delete();
        $question->blankAnswers()->delete();

        if ($type === QuestionType::Mcq) {
            foreach (array_values($data['options']) as $i => $option) {
                $question->options()->create([
                    'text' => $option['text'],
                    'is_correct' => filter_var($option['correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'position' => $i + 1,
                ]);
            }
        } elseif ($type === QuestionType::TrueFalse) {
            $answer = $data['correct'] === 'true';
            $question->options()->create(['text' => 'True', 'is_correct' => $answer, 'position' => 1]);
            $question->options()->create(['text' => 'False', 'is_correct' => ! $answer, 'position' => 2]);
        } else {
            foreach (array_values($data['blanks']) as $i => $raw) {
                foreach (QuestionRules::acceptedAnswers($raw) as $answer) {
                    $question->blankAnswers()->create(['blank_index' => $i, 'answer_text' => $answer]);
                }
            }
        }
    }
}
