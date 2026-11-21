<?php

namespace App\Support;

use App\Models\QuizAnswer;

/**
 * Shapes one snapshot question for the answer-review cards (student result page and
 * staff attempt detail). The answer fields are filled only when $showAnswers is true,
 * so a student who may not see answers never receives them.
 */
class QuizReview
{
    /**
     * @param  array<string, mixed>  $q  a questions_snapshot entry
     * @return array<string, mixed>
     */
    public static function question(array $q, int $number, ?QuizAnswer $answer, bool $showAnswers): array
    {
        $view = [
            'id' => (int) $q['id'],
            'number' => $number,
            'type' => $q['type'],
            'text' => (string) $q['text'],
            'segments' => $q['type'] === 'fill_blank' ? preg_split('/_{3,}/', (string) $q['text']) : [],
            'marks' => (int) $q['marks'],
            'awarded' => (int) ($answer?->marks_awarded ?? 0),
            'correct' => (bool) ($answer?->is_correct ?? false),
            'regraded' => $answer?->regraded_at !== null,
            'options' => [],
            'blanks' => [],
            'explanation' => null,
        ];

        if (! $showAnswers) {
            return $view;
        }

        if ($q['type'] === 'fill_blank') {
            $given = $answer?->text_answers ?? [];
            $tolerance = isset($q['numeric_tolerance']) ? (float) $q['numeric_tolerance'] : null;
            foreach ($q['blanks'] as $i => $accepted) {
                $text = trim((string) ($given[$i] ?? ''));
                $view['blanks'][] = [
                    'given' => $text,
                    'accepted' => $accepted,
                    'matched' => $text !== '' && AnswerMatcher::matches($text, $accepted, $tolerance),
                ];
            }
        } else {
            $chosen = array_map('intval', $answer?->selected_option_ids ?? []);
            foreach ($q['options'] as $o) {
                $view['options'][] = [
                    'text' => (string) $o['text'],
                    'isRight' => (bool) $o['correct'],
                    'chosen' => in_array((int) $o['id'], $chosen, true),
                ];
            }
        }
        $view['explanation'] = filled($q['explanation'] ?? null) ? (string) $q['explanation'] : null;

        return $view;
    }
}
