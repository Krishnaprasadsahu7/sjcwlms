<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;

beforeEach(function () {
    $this->course = Course::factory()->published()->create(['pass_percent' => 50, 'show_answers' => 'never']);
    $this->q = Question::factory()->for($this->course)->fillBlank('Fruit: ___', [['zucchinisecret']])->create(['explanation' => 'EXPLAINSECRET']);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create(['completed_lessons_at' => now()]);
});

it('never sends correct answers or explanations to the attempt page or save endpoint', function () {
    $mc = Question::factory()->for($this->course)->mcq(['RIGHTOPTION' => true, 'Wrong' => false])->create();
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course))->assertRedirect();
    $attempt = QuizAttempt::first();
    $html = $this->actingAs($this->student)->get(route('student.quiz.attempt', $attempt))->assertOk()->getContent();
    $correctId = $mc->options()->where('is_correct', true)->value('id');
    expect($html)->not->toContain('zucchinisecret')->not->toContain('EXPLAINSECRET')->not->toContain('is_correct')
        ->not->toMatch('/data-correct|"correct"/');
    $this->actingAs($this->student)->postJson(route('student.quiz.save', $attempt), ['answers' => [$this->q->id => ['x']]])
        ->assertOk()->assertExactJson(['saved' => true]);
});

it('submits, grades and shows answers only as the setting allows', function () {
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $attempt = QuizAttempt::first();
    $this->actingAs($this->student)->post(route('student.quiz.submit', $attempt), ['answers' => [$this->q->id => ['wrong']]])
        ->assertRedirect(route('student.quiz.result', $attempt));
    $this->actingAs($this->student)->get(route('student.quiz.result', $attempt))->assertSee('0%')->assertDontSee('zucchinisecret');
    $this->course->update(['show_answers' => 'after_attempt']);
    $this->actingAs($this->student)->get(route('student.quiz.result', $attempt))->assertSee('zucchinisecret')->assertSee('EXPLAINSECRET');
    $this->course->update(['show_answers' => 'after_pass']);
    $this->actingAs($this->student)->get(route('student.quiz.result', $attempt))->assertDontSee('zucchinisecret');
});

it('blocks other students, locked quizzes and attempts after passing', function () {
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $attempt = QuizAttempt::first();
    $this->actingAs(User::factory()->create())->get(route('student.quiz.attempt', $attempt))->assertNotFound();
    $this->actingAs(User::factory()->create())->post(route('student.quiz.submit', $attempt), [])->assertNotFound();
    $this->actingAs($this->student)->post(route('student.quiz.submit', $attempt), ['answers' => [$this->q->id => ['zucchinisecret']]]);
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course))->assertRedirect(route('student.courses.show', $this->course))->assertSessionHas('status');
    expect(QuizAttempt::count())->toBe(1);
    $locked = Enrollment::factory()->for($s2 = User::factory()->create())->for($this->course)->create();
    $this->actingAs($s2)->post(route('student.quiz.start', $this->course))->assertSessionHas('status');
    expect(QuizAttempt::count())->toBe(1);
});

it('shows the quiz state on the course page', function () {
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertSee('Start quiz')->assertSee('50%');
    $this->enrollment->update(['completed_lessons_at' => null]);
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertSee('Finish all lessons to unlock the quiz');
});

it('pre-fills saved answers and sends a submitted attempt to its result', function () {
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $attempt = QuizAttempt::first();
    $this->actingAs($this->student)->postJson(route('student.quiz.save', $attempt), ['answers' => [$this->q->id => ['banana']]])->assertOk();
    $this->actingAs($this->student)->get(route('student.quiz.attempt', $attempt))->assertSee('value="banana"', false);

    $this->actingAs($this->student)->post(route('student.quiz.submit', $attempt), []);
    $this->actingAs($this->student)->get(route('student.quiz.attempt', $attempt))->assertRedirect(route('student.quiz.result', $attempt));
    $this->actingAs($this->student)->postJson(route('student.quiz.save', $attempt), ['answers' => []])->assertStatus(409);
    $this->actingAs($this->student)->get(route('student.quiz.result', $attempt))
        ->assertSee('Not passed yet')->assertSee('Attempt 1')->assertSee('Try again')->assertDontSee('Failed');
});

it('shows resume, cooldown and passed states on the course page', function () {
    $this->course->update(['cooldown_hours' => 24, 'max_attempts' => 3]);
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $attempt = QuizAttempt::first();
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))
        ->assertSee('Quiz in progress')->assertSee('Resume quiz')->assertSee('0/1 answered');

    $this->actingAs($this->student)->post(route('student.quiz.submit', $attempt), ['answers' => [$this->q->id => ['nope']]]);
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))
        ->assertSee('Try again soon')->assertSee('Attempts 1 of 3')->assertSee('Not passed')->assertDontSee('Start quiz');

    $this->travel(25)->hours();
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $second = QuizAttempt::latest('id')->first();
    $this->actingAs($this->student)->post(route('student.quiz.submit', $second), ['answers' => [$this->q->id => ['zucchinisecret']]]);
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))
        ->assertSee('Passed!')->assertSee('1/1')->assertSee('(100%)', false)->assertSee('View result');
});

it('shows a refused start as a warning, not a success', function () {
    $this->enrollment->update(['completed_lessons_at' => null]);
    $this->actingAs($this->student)->followingRedirects()->post(route('student.quiz.start', $this->course))
        ->assertSee('Finish all lessons to unlock the quiz.')->assertSee('alert-warning', false)->assertDontSee('alert-success', false);
});

it('shows answers after passing when the setting is after_pass, and hides them from other students', function () {
    $this->course->update(['show_answers' => 'after_pass']);
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $attempt = QuizAttempt::first();
    $this->actingAs($this->student)->post(route('student.quiz.submit', $attempt), ['answers' => [$this->q->id => ['zucchinisecret']]]);
    expect($this->enrollment->fresh()->passed_at)->not->toBeNull();
    $this->actingAs($this->student)->get(route('student.quiz.result', $attempt))
        ->assertSee('Passed')->assertSee('zucchinisecret')->assertSee('EXPLAINSECRET');

    $other = User::factory()->create();
    $this->actingAs($other)->postJson(route('student.quiz.save', $attempt), ['answers' => []])->assertNotFound();
    $this->actingAs($other)->get(route('student.quiz.result', $attempt))->assertNotFound();
});

it('still shows a passed student their pass after the question bank is removed', function () {
    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course));
    $this->actingAs($this->student)->post(route('student.quiz.submit', QuizAttempt::first()), ['answers' => [$this->q->id => ['zucchinisecret']]]);
    $this->course->questions()->delete();
    expect(Question::withTrashed()->find($this->q->id)->trashed())->toBeTrue();
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))
        ->assertSee('Passed!')->assertDontSee('Quiz coming soon');
});
