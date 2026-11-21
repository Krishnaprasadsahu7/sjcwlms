<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;

it('falls back to the department pass percent', function () {
    $d = Department::factory()->create(['default_pass_percent' => 60]);
    expect(Course::factory()->for($d)->create()->passPercent())->toBe(60)
        ->and(Course::factory()->for($d)->create(['pass_percent' => 75])->passPercent())->toBe(75);
});

it('counts blanks and snapshots a fill-in question with its accepted answers', function () {
    $q = Question::factory()->fillBlank('A ___ and a ____ .', [['cat', 'kitten'], ['dog']])->create();
    expect($q->blankCount())->toBe(2)
        ->and($q->toSnapshot())->toMatchArray(['id' => $q->id, 'type' => 'fill_blank', 'blanks' => [['cat', 'kitten'], ['dog']], 'options' => []]);
});

it('snapshots options in position order with correct flags', function () {
    $q = Question::factory()->mcq(['Paris' => true, 'Rome' => false, 'Oslo' => false])->create();
    expect(collect($q->toSnapshot()['options'])->pluck('text')->all())->toBe(['Paris', 'Rome', 'Oslo'])
        ->and($q->toSnapshot()['options'][0]['correct'])->toBeTrue();
});

it('hides soft-deleted questions from the course but keeps the row', function () {
    $q = Question::factory()->trueFalse()->create();
    $q->delete();
    expect($q->course->questions()->count())->toBe(0)->and(Question::withTrashed()->find($q->id))->not->toBeNull();
});

it('finds the first passing attempt by submission time', function () {
    $e = Enrollment::factory()->create();
    QuizAttempt::factory()->for($e)->create(['submitted_at' => now()->subDays(3), 'passed' => false]);
    $first = QuizAttempt::factory()->for($e)->create(['submitted_at' => now()->subDays(2), 'passed' => true]);
    QuizAttempt::factory()->for($e)->create(['submitted_at' => now()->subDay(), 'passed' => true]);
    expect($e->firstPassingAttempt()->id)->toBe($first->id);
});
