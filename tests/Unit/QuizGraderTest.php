<?php

use App\Services\Quiz\QuizGrader;

$mcq = fn (bool $multi, array $flags) => ['type' => 'mcq', 'marks' => 2, 'allow_multiple' => $multi, 'numeric_tolerance' => null,
    'options' => collect($flags)->map(fn ($c, $i) => ['id' => $i + 1, 'text' => "O$i", 'correct' => $c])->values()->all(), 'blanks' => []];

it('grades single and multiple choice all-or-nothing', function () use ($mcq) {
    expect(QuizGrader::grade($mcq(false, [true, false]), [1]))->toBe(['correct' => true, 'marks' => 2])
        ->and(QuizGrader::grade($mcq(false, [true, false]), [2])['marks'])->toBe(0)
        ->and(QuizGrader::grade($mcq(true, [true, true, false]), [1, 2])['correct'])->toBeTrue()
        ->and(QuizGrader::grade($mcq(true, [true, true, false]), [1])['correct'])->toBeFalse()
        ->and(QuizGrader::grade($mcq(true, [true, true, false]), [1, 2, 3])['correct'])->toBeFalse()
        ->and(QuizGrader::grade($mcq(false, [true, false]), [])['correct'])->toBeFalse()
        ->and(QuizGrader::grade($mcq(false, [true, false]), [99])['correct'])->toBeFalse();
});

it('requires every blank to be right', function () {
    $q = ['type' => 'fill_blank', 'marks' => 3, 'allow_multiple' => false, 'numeric_tolerance' => null, 'options' => [], 'blanks' => [['cat'], ['dog', 'puppy']]];
    expect(QuizGrader::grade($q, ['CAT', 'Puppy.']))->toBe(['correct' => true, 'marks' => 3])
        ->and(QuizGrader::grade($q, ['cat', 'cow'])['marks'])->toBe(0)
        ->and(QuizGrader::grade($q, ['cat'])['correct'])->toBeFalse();
});

it('grades true/false', function () {
    $q = ['type' => 'true_false', 'marks' => 1, 'allow_multiple' => false, 'numeric_tolerance' => null, 'blanks' => [],
        'options' => [['id' => 7, 'text' => 'True', 'correct' => false], ['id' => 8, 'text' => 'False', 'correct' => true]]];
    expect(QuizGrader::grade($q, [8])['correct'])->toBeTrue()->and(QuizGrader::grade($q, [7])['correct'])->toBeFalse();
});

it('applies numeric tolerance to fill-in-the-blank', function () {
    $q = ['type' => 'fill_blank', 'marks' => 2, 'allow_multiple' => false, 'numeric_tolerance' => 0.01, 'options' => [], 'blanks' => [['3.14']]];
    expect(QuizGrader::grade($q, ['3.140']))->toBe(['correct' => true, 'marks' => 2])
        ->and(QuizGrader::grade($q, ['3.2']))->toBe(['correct' => false, 'marks' => 0]);
});

it('treats empty blanks as wrong and ignores extra answers', function () {
    $q = ['type' => 'fill_blank', 'marks' => 2, 'allow_multiple' => false, 'numeric_tolerance' => null, 'options' => [], 'blanks' => [['cat']]];
    expect(QuizGrader::grade($q, ['  ']))->toBe(['correct' => false, 'marks' => 0])
        ->and(QuizGrader::grade($q, ['']))->toBe(['correct' => false, 'marks' => 0])
        ->and(QuizGrader::grade($q, ['cat', 'junk', 'more']))->toBe(['correct' => true, 'marks' => 2]);
});
