<?php

namespace Database\Factories;

use App\Enums\QuestionType;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Question;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'type' => QuestionType::Mcq,
            'text' => fake()->sentence().'?',
            'allow_multiple' => false,
            'marks' => 1,
            'position' => fake()->unique()->numberBetween(1, 1000000),
        ];
    }

    /** A question of the lesson's quiz (and so of its course). */
    public function inLesson(Lesson $lesson): static
    {
        return $this->state(fn () => ['course_id' => $lesson->course_id, 'lesson_id' => $lesson->id]);
    }

    /** @param array<string, bool> $options option text => is correct */
    public function mcq(array $options = ['A' => true, 'B' => false], bool $multiple = false): static
    {
        return $this->state(fn () => ['type' => QuestionType::Mcq, 'allow_multiple' => $multiple])
            ->afterCreating(fn (Question $q) => $this->createOptions($q, $options));
    }

    public function trueFalse(bool $answer = true): static
    {
        return $this->state(fn () => ['type' => QuestionType::TrueFalse, 'allow_multiple' => false])
            ->afterCreating(fn (Question $q) => $this->createOptions($q, ['True' => $answer, 'False' => ! $answer]));
    }

    /** @param array<int, array<int, string>> $blanks accepted answers per blank */
    public function fillBlank(string $text = 'The ___ is red.', array $blanks = [['apple']], ?float $tolerance = null): static
    {
        return $this->state(fn () => ['type' => QuestionType::FillBlank, 'text' => $text, 'numeric_tolerance' => $tolerance])
            ->afterCreating(function (Question $q) use ($blanks) {
                foreach (array_values($blanks) as $index => $accepted) {
                    foreach ($accepted as $answer) {
                        $q->blankAnswers()->create(['blank_index' => $index, 'answer_text' => $answer]);
                    }
                }
            });
    }

    private function createOptions(Question $q, array $options): void
    {
        $position = 1;
        foreach ($options as $text => $correct) {
            $q->options()->create(['text' => (string) $text, 'is_correct' => $correct, 'position' => $position++]);
        }
    }
}
