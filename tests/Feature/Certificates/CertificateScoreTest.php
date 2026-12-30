<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Services\Quiz\CertificateScore;

// Lesson quizzes share 30 marks equally, the final quiz is worth 70; the total is out of 100.

beforeEach(function () {
    $this->course = Course::factory()->create();
    $this->e = Enrollment::factory()->for($this->course)->create();
    $this->lesson = function (int $position, bool $quiz = true): Lesson {
        $l = Lesson::factory()->textOnly()->for($this->course)->create(['position' => $position]);
        if ($quiz) {
            Question::factory()->inLesson($l)->trueFalse(true)->create();
        }

        return $l;
    };
    $this->lessonAttempt = fn (Lesson $l, int $got, int $of, bool $passed = true, string $at = '2026-12-29 10:00:00') => QuizAttempt::factory()->for($this->e)->create([
        'lesson_id' => $l->id, 'marks_obtained' => $got, 'marks_total' => $of,
        'percent' => intdiv($got * 100, $of), 'passed' => $passed, 'submitted_at' => $at,
    ]);
    $this->final = fn (int $got, int $of) => QuizAttempt::factory()->for($this->e)->create([
        'marks_obtained' => $got, 'marks_total' => $of, 'percent' => intdiv($got * 100, $of),
        'passed' => true, 'submitted_at' => '2026-12-29 11:00:00',
    ]);
});

it('gives each lesson an equal share of 30 and the final quiz 70', function () {
    // 4 lesson quizzes, 7.5 marks each: 100%, 50%, 75%, 100% → 24.375; final 60/80 = 75% → 52.5.
    foreach ([[10, 10], [3, 6], [15, 20], [4, 4]] as $i => [$got, $of]) {
        ($this->lessonAttempt)(($this->lesson)($i + 1), $got, $of);
    }
    $s = CertificateScore::for($this->e, ($this->final)(60, 80));

    expect($s->marks())->toBe('76.8')->and($s->percent())->toBe(76);
});

it('splits the 30 by six when six lessons have quizzes', function () {
    for ($i = 1; $i <= 6; $i++) {
        ($this->lessonAttempt)(($this->lesson)($i), 4, 5); // 80% each → 4 of 5 marks
    }
    $s = CertificateScore::for($this->e, ($this->final)(20, 20));

    expect($s->marks())->toBe('94')->and($s->percent())->toBe(94);
});

it('counts the best passing attempt of a lesson and ignores failed ones', function () {
    $l = ($this->lesson)(1);
    ($this->lessonAttempt)($l, 1, 10, passed: false);
    ($this->lessonAttempt)($l, 6, 10, at: '2026-12-29 10:01:00');
    ($this->lessonAttempt)($l, 9, 10, at: '2026-12-29 10:02:00');
    $s = CertificateScore::for($this->e, ($this->final)(10, 10));

    expect($s->marks())->toBe('97'); // 27 + 70
});

it('leaves out lessons without a quiz and lesson quizzes not passed', function () {
    ($this->lesson)(1, quiz: false);
    ($this->lessonAttempt)(($this->lesson)(2), 5, 10);          // 50% → the whole 30 shared by this one
    ($this->lessonAttempt)(($this->lesson)(3), 1, 10, passed: false);
    $s = CertificateScore::for($this->e, ($this->final)(10, 10));

    expect($s->marks())->toBe('85'); // 15 + 70
});

it('counts the lesson quizzes for the full 100 when there is no final quiz pass', function () {
    ($this->lessonAttempt)(($this->lesson)(1), 6, 8);  // 75%
    ($this->lessonAttempt)(($this->lesson)(2), 6, 6);  // 100%
    $s = CertificateScore::for($this->e, null);

    expect($s->marks())->toBe('87.5')->and($s->percent())->toBe(87);
});

it('counts the final quiz for the full 100 when no lesson has a quiz', function () {
    ($this->lesson)(1, quiz: false);
    $s = CertificateScore::for($this->e, ($this->final)(18, 20));

    expect($s->marks())->toBe('90')->and($s->percent())->toBe(90);
});

it('has no score when nothing counts', function () {
    ($this->lesson)(1, quiz: false);

    expect(CertificateScore::for($this->e, null))->toBeNull();
});

it('rounds down so nothing shows above what was earned', function () {
    ($this->lessonAttempt)(($this->lesson)(1), 2, 3); // 20
    $s = CertificateScore::for($this->e, ($this->final)(1, 3)); // 23.33…

    expect($s->marks())->toBe('43.3')->and($s->percent())->toBe(43);
});

it('gives full marks as exactly 100', function () {
    ($this->lessonAttempt)(($this->lesson)(1), 3, 3);
    ($this->lessonAttempt)(($this->lesson)(2), 7, 7);
    ($this->lessonAttempt)(($this->lesson)(3), 9, 9);
    $s = CertificateScore::for($this->e, ($this->final)(11, 11));

    expect($s->marks())->toBe('100')->and($s->percent())->toBe(100);
});
