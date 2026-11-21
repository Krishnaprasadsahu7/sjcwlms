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
