<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\User;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizRegrader;

beforeEach(function () {
    $this->course = Course::factory()->published()->create(['pass_percent' => 100]);
    $this->q = Question::factory()->for($this->course)->fillBlank('Colour: ___', [['grey']])->create();
    $this->admin = User::factory()->deptAdmin($this->course->department)->create();
    $this->student = User::factory()->create(['name' => 'Kiran', 'department_id' => Department::factory()->create(['code' => 'ANAT'])->id]);
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now()]);
    $svc = app(QuizAttempts::class);
    $this->attempt = $svc->submit($svc->start($this->enrollment, now()), [$this->q->id => ['Gray']], now());
});

it('lists attempts with home department and typed answers to review', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.results', $this->course))
        ->assertOk()->assertSee('Kiran')->assertSee('ANAT')->assertSee('Failed')->assertSee('Gray')->assertSee('Accept this answer');
    $this->actingAs($this->admin)->get(route('admin.quiz-attempts.show', $this->attempt))->assertOk()->assertSee('grey')->assertSee('Gray');
});

it('re-grades upward, creates the pass and audits it', function () {
    expect($this->enrollment->fresh()->passed_at)->toBeNull();
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => 'gray'])->assertRedirect();
    expect($this->attempt->fresh())->passed->toBeTrue()->percent->toBe(100)
        ->and($this->enrollment->fresh()->passed_at)->not->toBeNull()
        ->and($this->q->blankAnswers()->pluck('answer_text')->all())->toBe(['grey', 'gray'])
        ->and(AuditLog::where('action', 'quiz.regraded')->exists())->toBeTrue();
});

it('never lowers a score and ignores duplicate answers', function () {
    $this->attempt->answers()->update(['is_correct' => true, 'marks_awarded' => 1]);
    $this->attempt->update(['marks_obtained' => 1, 'percent' => 100, 'passed' => true]);
    expect(app(QuizRegrader::class)->acceptAnswer($this->q, 0, 'GREY.'))->toBe(0)
        ->and($this->q->blankAnswers()->count())->toBe(1)
        ->and($this->attempt->fresh()->marks_obtained)->toBe(1);
});

it('limits results and re-grading to the course staff', function () {
    $other = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($other)->get(route('admin.courses.quiz.results', $this->course))->assertForbidden();
    $this->actingAs($other)->get(route('admin.quiz-attempts.show', $this->attempt))->assertForbidden();
    $this->actingAs($other)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => 'gray'])->assertForbidden();
    $this->actingAs($this->student)->get(route('admin.courses.quiz.results', $this->course))->assertForbidden();
});

it('groups typed answers by normalised value and drops ones already accepted', function () {
    $svc = app(QuizAttempts::class);
    foreach (['gray ', 'GRAY.', 'silver'] as $typed) {
        $e = Enrollment::factory()->for($this->course)->create(['completed_lessons_at' => now()]);
        $svc->submit($svc->start($e, now()), [$this->q->id => [$typed]], now());
    }
    $html = $this->actingAs($this->admin)->get(route('admin.courses.quiz.results', [$this->course, 'tab' => 'review']))->assertOk()->getContent();
    expect($html)->toContain('×3 students')->toContain('silver')->toContain('×1 student');

    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => 'Gray'])
        ->assertRedirect(route('admin.courses.quiz.results', [$this->course, 'tab' => 'review']))
        ->assertSessionHas('status', 'Accepted "Gray". 3 attempts re-marked, 3 students now pass.');
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.results', [$this->course, 'tab' => 'review']))
        ->assertDontSee('×3 students')->assertSee('silver');
    expect($this->attempt->fresh()->questions_snapshot[0]['blanks'][0])->toBe(['grey', 'Gray'])
        ->and($this->attempt->answers()->first()->regraded_at)->not->toBeNull();
});

it('only re-marks attempts whose snapshot holds the question', function () {
    $other = Question::factory()->for($this->course)->fillBlank('Sky: ___', [['blue']])->create();
    $e = Enrollment::factory()->for($this->course)->create(['completed_lessons_at' => now()]);
    $svc = app(QuizAttempts::class);
    $later = $svc->submit($svc->start($e, now()), [$this->q->id => ['nope'], $other->id => ['azure']], now());
    $before = $this->attempt->fresh()->questions_snapshot;

    expect(app(QuizRegrader::class)->acceptAnswer($other, 0, 'azure'))->toBe(1)
        ->and($this->attempt->fresh()->questions_snapshot)->toBe($before)
        ->and($later->fresh()->marks_obtained)->toBe(1)->and($later->fresh()->passed)->toBeFalse();
});

it('validates accepted answers', function () {
    $mcq = Question::factory()->for($this->course)->mcq(['A' => true, 'B' => false])->create();
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $mcq), ['blank_index' => 0, 'answer_text' => 'A'])->assertSessionHasErrors('answer_text');
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 1, 'answer_text' => 'gray'])->assertSessionHasErrors('blank_index');
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => str_repeat('a', 256)])->assertSessionHasErrors('answer_text');
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => ' GREY. '])
        ->assertSessionHas('status_tone', 'warning');
    expect($this->q->blankAnswers()->count())->toBe(1)->and(AuditLog::where('action', 'quiz.regraded')->exists())->toBeFalse();
});

it('re-checks past attempts when an already accepted answer is accepted again', function () {
    // Added through the question editor, so no re-grade ran.
    $this->q->blankAnswers()->create(['blank_index' => 0, 'answer_text' => 'gray']);
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => 'Gray'])
        ->assertSessionHas('status', '"Gray" is already accepted for blank 1. Re-checked past attempts: 1 attempt re-marked, 1 student now passes.');
    expect($this->attempt->fresh())->passed->toBeTrue()->percent->toBe(100)
        ->and($this->enrollment->fresh()->passed_at)->not->toBeNull()
        ->and($this->q->blankAnswers()->count())->toBe(2)
        ->and(AuditLog::where('action', 'quiz.regraded')->first()->details['attempts_changed'] ?? null)->toBe(1);
});

it('lists editor-added answers as accepted but not yet re-marked, and re-marks them', function () {
    $this->q->blankAnswers()->create(['blank_index' => 0, 'answer_text' => 'Gray']);
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.results', [$this->course, 'tab' => 'review']))
        ->assertSee('Gray')->assertSee('Accepted, not yet re-marked')->assertSee('Re-mark');
    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => 'Gray'])->assertRedirect();
    expect($this->attempt->fresh()->percent)->toBe(100);
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.results', [$this->course, 'tab' => 'review']))
        ->assertDontSee('Accepted, not yet re-marked')->assertSee('Nothing to review');
});

it('completes a partially applied re-grade on retry', function () {
    $svc = app(QuizAttempts::class);
    $e2 = Enrollment::factory()->for($this->course)->create(['completed_lessons_at' => now()]);
    $second = $svc->submit($svc->start($e2, now()), [$this->q->id => ['gray']], now());
    // As if the first run added the answer and re-marked only the first attempt before failing.
    $this->q->blankAnswers()->create(['blank_index' => 0, 'answer_text' => 'gray']);
    $snapshot = $this->attempt->questions_snapshot;
    $snapshot[0]['blanks'][0][] = 'gray';
    $this->attempt->update(['questions_snapshot' => $snapshot, 'marks_obtained' => 1, 'percent' => 100, 'passed' => true]);
    $this->attempt->answers()->update(['is_correct' => true, 'marks_awarded' => 1]);

    $result = app(QuizRegrader::class)->accept($this->q, 0, 'gray');
    expect($result['added'])->toBeFalse()->and($result['attempts'])->toBe(1)
        ->and($second->fresh()->passed)->toBeTrue()->and($e2->fresh()->passed_at)->not->toBeNull()
        ->and($this->enrollment->fresh()->passed_at)->not->toBeNull()
        ->and($this->attempt->fresh()->questions_snapshot[0]['blanks'][0])->toBe(['grey', 'gray']);
});

it('leaves attempts made on an older version of the question alone', function () {
    $this->q->update(['text' => 'Shade: ___']);
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.results', [$this->course, 'tab' => 'review']))
        ->assertDontSee('Gray')->assertSee('Nothing to review');
    $before = $this->attempt->fresh()->questions_snapshot;

    $this->actingAs($this->admin)->post(route('admin.questions.accept-answer', $this->q), ['blank_index' => 0, 'answer_text' => 'gray'])
        ->assertSessionHas('status', 'Accepted "gray". No past attempts needed re-marking. 1 older attempt used a different version of this question and was not changed.');
    expect($this->attempt->fresh())->passed->toBeFalse()->marks_obtained->toBe(0)
        ->and($this->attempt->fresh()->questions_snapshot)->toBe($before)
        ->and(AuditLog::where('action', 'quiz.regraded')->first()->details['skipped'] ?? null)->toBe(1);
});

it('labels the answer as the student\'s on the staff attempt detail', function () {
    $this->actingAs($this->admin)->get(route('admin.quiz-attempts.show', $this->attempt))
        ->assertSee('Student&#039;s answer', false)->assertDontSee('Your answer');
});

it('hides answers in the review card unless asked to show them', function () {
    $q = \App\Support\QuizReview::question($this->attempt->questions_snapshot[0], 1, $this->attempt->answers()->first(), true);
    $this->blade('<x-quiz-review-card :q="$q" />', ['q' => $q])->assertDontSee('Accepted:')->assertDontSee('Gray');
    $this->blade('<x-quiz-review-card :q="$q" :show-answers="true" />', ['q' => $q])->assertSee('Accepted:')->assertSee('Your answer');
});

it('indexes quiz answers by question', function () {
    expect(\Illuminate\Support\Facades\Schema::hasIndex('quiz_answers', ['question_id']))->toBeTrue();
});
