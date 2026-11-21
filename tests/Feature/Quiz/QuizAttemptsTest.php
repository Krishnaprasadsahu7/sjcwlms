<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizUnavailableException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    $this->course = Course::factory()->published()->create(['pass_percent' => 50]);
    $this->q1 = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->q2 = Question::factory()->for($this->course)->fillBlank('The ___ is red.', [['apple']])->create(['position' => 2]);
    $this->enrollment = Enrollment::factory()->for($this->course)->create(['completed_lessons_at' => now()]);
    $this->svc = app(QuizAttempts::class);
    $this->trueId = fn (QuizAttempt $a) => collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id'];
});

it('unlocks only after all lessons and when questions exist', function () {
    $this->enrollment->update(['completed_lessons_at' => null]);
    expect($this->svc->availability($this->enrollment, now())->reason)->toBe('lessons_incomplete');
    $this->enrollment->update(['completed_lessons_at' => now()]);
    $this->course->questions()->delete();
    expect($this->svc->availability($this->enrollment->fresh(), now())->reason)->toBe('no_questions');
});

it('grades a submitted attempt from its snapshot and records the first pass', function () {
    $a = $this->svc->start($this->enrollment, now());
    $graded = $this->svc->submit($a, [$this->q1->id => [($this->trueId)($a)], $this->q2->id => ['APPLE.']], now());
    expect($graded)->marks_obtained->toBe(2)->marks_total->toBe(2)->percent->toBe(100)->passed->toBeTrue()
        ->and($this->enrollment->fresh()->passed_at)->not->toBeNull()
        ->and($this->svc->availability($this->enrollment->fresh(), now())->reason)->toBe('passed');
    expect(fn () => $this->svc->start($this->enrollment->fresh(), now()))->toThrow(QuizUnavailableException::class);
});

it('keeps old attempts unchanged when questions are edited later', function () {
    $a = $this->svc->submit($this->svc->start($this->enrollment, now()), [$this->q2->id => ['apple']], now());
    $this->q2->blankAnswers()->update(['answer_text' => 'cherry']);
    $this->q2->update(['text' => 'Changed ___']);
    expect($a->fresh()->questions_snapshot[1]['blanks'])->toBe([['apple']])->and($a->fresh()->marks_obtained)->toBe(1);
});

it('resumes the open attempt instead of starting a second one', function () {
    $a = $this->svc->start($this->enrollment, now());
    expect($this->svc->start($this->enrollment->fresh(), now())->id)->toBe($a->id)
        ->and(QuizAttempt::count())->toBe(1);
});

it('enforces max attempts and cooldown', function () {
    $this->course->update(['max_attempts' => 2, 'cooldown_hours' => 12]);
    $this->svc->submit($this->svc->start($this->enrollment, now()), [], now());
    $av = $this->svc->availability($this->enrollment->fresh(), now()->addHour());
    expect($av->reason)->toBe('cooldown')->and($av->nextAllowedAt->equalTo(now()->addHours(12)))->toBeTrue();
    $this->svc->submit($this->svc->start($this->enrollment->fresh(), now()->addHours(13)), [], now()->addHours(13));
    expect($this->svc->availability($this->enrollment->fresh(), now()->addDays(5))->reason)->toBe('max_attempts');
});

it('draws a random subset and shuffles without losing questions', function () {
    Question::factory()->for($this->course)->trueFalse()->count(8)->create();
    $this->course->update(['questions_per_attempt' => 4, 'shuffle' => true]);
    $a = $this->svc->start($this->enrollment, now());
    $ids = collect($a->questions_snapshot)->pluck('id');
    expect($ids)->toHaveCount(4)->and($ids->unique())->toHaveCount(4)
        ->and($this->course->questions()->pluck('id')->intersect($ids))->toHaveCount(4)
        ->and($a->answers()->count())->toBe(4);
});

it('uses server time: late payloads are ignored and drafts saved before expiry are graded', function () {
    $this->course->update(['time_limit_minutes' => 10]);
    $a = $this->svc->start($this->enrollment, now());
    $this->svc->saveDraft($a, [$this->q2->id => ['apple']], now()->addMinutes(5));
    $this->svc->saveDraft($a, [$this->q1->id => [($this->trueId)($a)]], now()->addMinutes(11));   // too late: ignored
    $graded = $this->svc->submit($a->fresh(), [$this->q1->id => [($this->trueId)($a)]], now()->addMinutes(30));
    expect($graded->marks_obtained)->toBe(1)->and($graded->submitted_at->equalTo($a->expires_at))->toBeTrue();
});

it('finalises an abandoned expired attempt lazily', function () {
    $this->course->update(['time_limit_minutes' => 5]);
    $a = $this->svc->start($this->enrollment, now());
    $this->svc->finalizeExpired($this->enrollment, now()->addMinutes(4));
    expect($a->fresh()->submitted_at)->toBeNull();
    $this->svc->finalizeExpired($this->enrollment, now()->addMinutes(6));
    expect($a->fresh()->submitted_at)->not->toBeNull();
});

it('records pass from the earliest passing attempt only once', function () {
    $this->course->update(['pass_percent' => 100]);
    $this->svc->submit($this->svc->start($this->enrollment, now()), [], now());
    expect($this->enrollment->fresh()->passed_at)->toBeNull();
});

// Additional coverage for the controller rulings.

it('draws the whole bank when it is smaller than questions per attempt, in position order without shuffle', function () {
    $this->course->update(['questions_per_attempt' => 1000]);
    $a = $this->svc->start($this->enrollment, now());
    expect(collect($a->questions_snapshot)->pluck('id')->all())->toBe([$this->q1->id, $this->q2->id])
        ->and($a->pass_percent)->toBe(50)
        ->and($a->expires_at)->toBeNull();
});

it('sets expires_at from the time limit and the start time', function () {
    $this->course->update(['time_limit_minutes' => 15]);
    $a = $this->svc->start($this->enrollment, now());
    expect($a->started_at->equalTo(now()))->toBeTrue()
        ->and($a->expires_at->equalTo(now()->addMinutes(15)))->toBeTrue();
});

it('reports the open attempt in availability and refuses a draft course', function () {
    $a = $this->svc->start($this->enrollment, now());
    $av = $this->svc->availability($this->enrollment->fresh(), now());
    expect($av->canStart)->toBeTrue()->and($av->reason)->toBeNull()->and($av->openAttempt->id)->toBe($a->id)
        ->and($av->attemptsUsed)->toBe(0);

    $draft = Course::factory()->create();
    Question::factory()->for($draft)->trueFalse()->create();
    $e = Enrollment::factory()->for($draft)->create(['completed_lessons_at' => now()]);
    expect($this->svc->availability($e, now())->reason)->toBe('draft');
    try {
        $this->svc->start($e, now());
        $this->fail('expected QuizUnavailableException');
    } catch (QuizUnavailableException $ex) {
        expect($ex->reason)->toBe('draft');
    }
});

it('does not grade twice when submitted twice', function () {
    $a = $this->svc->start($this->enrollment, now());
    $first = $this->svc->submit($a, [$this->q1->id => [($this->trueId)($a)]], now());
    $second = $this->svc->submit($a, [$this->q1->id => [($this->trueId)($a)], $this->q2->id => ['apple']], now()->addMinute());
    expect($second->id)->toBe($first->id)
        ->and($second->marks_obtained)->toBe(1)
        ->and($second->submitted_at->equalTo($first->submitted_at))->toBeTrue()
        ->and($a->answers()->where('question_id', $this->q2->id)->value('text_answers'))->toBeNull();
});

it('drops unknown questions, foreign options, extra blanks and malformed shapes', function () {
    $other = Question::factory()->trueFalse()->create();
    $a = $this->svc->start($this->enrollment, now());
    $this->svc->saveDraft($a, [
        $this->q1->id => [($this->trueId)($a), $other->options()->value('id'), 'junk', ['nested']],
        $this->q2->id => ['apple', 'extra', str_repeat('x', 300)],
        $other->id => [$other->options()->value('id')],
        'garbage' => 'value',
    ], now());
    $answers = $a->answers()->get()->keyBy('question_id');
    expect($answers)->toHaveCount(2)
        ->and($answers[$this->q1->id]->selected_option_ids)->toBe([($this->trueId)($a)])
        ->and($answers[$this->q2->id]->text_answers)->toBe(['apple']);

    $this->svc->saveDraft($a, [$this->q1->id => 'not-an-array', $this->q2->id => [['nested'], 5]], now());
    $answers = $a->answers()->get()->keyBy('question_id');
    expect($answers[$this->q1->id]->selected_option_ids)->toBe([($this->trueId)($a)])
        ->and($answers[$this->q2->id]->text_answers)->toBe([null]);

    $this->svc->saveDraft($a, [$this->q2->id => [str_repeat('y', 300)]], now());
    expect(mb_strlen($a->answers()->where('question_id', $this->q2->id)->first()->text_answers[0]))->toBe(255);
});

it('ignores drafts on a submitted attempt', function () {
    $a = $this->svc->submit($this->svc->start($this->enrollment, now()), [], now());
    $this->svc->saveDraft($a, [$this->q2->id => ['apple']], now());
    expect($a->answers()->where('question_id', $this->q2->id)->value('text_answers'))->toBeNull();
});

it('accepts answers within the 30 second grace period and stamps submitted_at at expiry', function () {
    $this->course->update(['time_limit_minutes' => 10]);
    $a = $this->svc->start($this->enrollment, now());
    $graded = $this->svc->submit($a, [$this->q2->id => ['apple']], now()->addMinutes(10)->addSeconds(20));
    expect($graded->marks_obtained)->toBe(1)->and($graded->submitted_at->equalTo($a->expires_at))->toBeTrue();
});

it('picks the first passing attempt deterministically when two pass in the same second', function () {
    $later = QuizAttempt::factory()->for($this->enrollment)->create(['submitted_at' => now(), 'passed' => true]);
    $earlier = QuizAttempt::factory()->for($this->enrollment)->create(['submitted_at' => now(), 'passed' => true]);
    $ids = [$later->id, $earlier->id];
    // InnoDB often returns ties in id order anyway, so also pin the explicit tie-break in the SQL.
    DB::enableQueryLog();
    expect($this->enrollment->firstPassingAttempt()->id)->toBe(min($ids))
        ->and(collect(DB::getQueryLog())->last()['query'])->toContain('order by `submitted_at` asc, `id` asc');
});

it('keeps passed_at at the earliest passing attempt', function () {
    $first = QuizAttempt::factory()->for($this->enrollment)->create(['submitted_at' => now()->subDay(), 'passed' => true]);
    $this->svc->recordPass($this->enrollment);
    QuizAttempt::factory()->for($this->enrollment)->create(['submitted_at' => now(), 'passed' => true]);
    $this->svc->recordPass($this->enrollment->fresh());
    expect($this->enrollment->fresh()->passed_at->equalTo($first->submitted_at))->toBeTrue();
});

it('finalises an expired open attempt before starting a new one', function () {
    $this->course->update(['time_limit_minutes' => 5]);
    $a = $this->svc->start($this->enrollment, now());
    $b = $this->svc->start($this->enrollment->fresh(), now()->addMinutes(10));
    expect($b->id)->not->toBe($a->id)
        ->and($a->fresh()->submitted_at->equalTo($a->expires_at))->toBeTrue();
});

it('keeps the finalised expired attempt when start is then refused for cooldown', function () {
    $this->course->update(['time_limit_minutes' => 5, 'cooldown_hours' => 12]);
    $a = $this->svc->start($this->enrollment, now());
    expect(fn () => $this->svc->start($this->enrollment->fresh(), now()->addMinutes(10)))
        ->toThrow(fn (QuizUnavailableException $e) => expect($e->reason)->toBe('cooldown'));
    expect($a->fresh()->submitted_at?->equalTo($a->expires_at))->toBeTrue();
});

it('records the pass of an expired draft when start is then refused as passed', function () {
    $this->course->update(['time_limit_minutes' => 5]);
    $a = $this->svc->start($this->enrollment, now());
    $this->svc->saveDraft($a, [$this->q1->id => [($this->trueId)($a)], $this->q2->id => ['apple']], now()->addMinutes(2));
    expect(fn () => $this->svc->start($this->enrollment->fresh(), now()->addMinutes(10)))
        ->toThrow(fn (QuizUnavailableException $e) => expect($e->reason)->toBe('passed'));
    expect($a->fresh())->submitted_at->not->toBeNull()->passed->toBeTrue()
        ->and($this->enrollment->fresh()->passed_at?->equalTo($a->expires_at))->toBeTrue();
});

it('keeps the payload of a submit at exactly expires_at plus 30 seconds', function () {
    $this->course->update(['time_limit_minutes' => 10]);
    $a = $this->svc->start($this->enrollment, now());
    $graded = $this->svc->submit($a, [$this->q2->id => ['apple']], $a->expires_at->copy()->addSeconds(30));
    expect($graded->marks_obtained)->toBe(1)->and($graded->submitted_at->equalTo($a->expires_at))->toBeTrue();
});

it('stamps submitted_at with now for a submit at exactly expires_at', function () {
    $this->course->update(['time_limit_minutes' => 10]);
    $a = $this->svc->start($this->enrollment, now());
    $at = $a->expires_at->copy();
    $graded = $this->svc->submit($a, [$this->q2->id => ['apple']], $at);
    expect($graded->marks_obtained)->toBe(1)->and($graded->submitted_at->equalTo($at))->toBeTrue();
});

it('reports passed before lessons or questions, once nothing is open', function () {
    $a = $this->svc->start($this->enrollment, now());
    $this->svc->submit($a, [$this->q1->id => [($this->trueId)($a)], $this->q2->id => ['apple']], now());
    $this->course->questions()->delete();
    expect($this->svc->availability($this->enrollment->fresh(), now())->reason)->toBe('passed');
    $this->enrollment->update(['completed_lessons_at' => null]);
    expect($this->svc->availability($this->enrollment->fresh(), now())->reason)->toBe('passed');
    $this->course->update(['status' => \App\Enums\CourseStatus::Draft]);
    expect($this->svc->availability($this->enrollment->fresh()->load('course'), now())->reason)->toBe('draft');
});
