<?php

use App\Enums\ShowAnswers;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\User;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->admin = User::factory()->deptAdmin($this->course->department)->create();
});

it('saves quiz settings and audits them', function () {
    $this->actingAs($this->admin)->put(route('admin.courses.quiz.update', $this->course), [
        'pass_percent' => 70, 'questions_per_attempt' => 5, 'shuffle' => 1, 'time_limit_minutes' => 20,
        'max_attempts' => 3, 'cooldown_hours' => 24, 'show_answers' => 'after_attempt',
    ])->assertRedirect();
    expect($this->course->fresh())->pass_percent->toBe(70)->shuffle->toBeTrue()->show_answers->toBe(ShowAnswers::AfterAttempt)
        ->and(AuditLog::where('action', 'quiz.settings_updated')->exists())->toBeTrue();
    $this->actingAs($this->admin)->put(route('admin.courses.quiz.update', $this->course), ['pass_percent' => 0, 'show_answers' => 'always'])
        ->assertSessionHasErrors(['pass_percent', 'show_answers']);
});

it('creates each question type with validation', function () {
    $post = fn (array $d) => $this->actingAs($this->admin)->post(route('admin.courses.questions.store', $this->course), $d + ['marks' => 1]);
    $post(['type' => 'mcq', 'text' => 'Capital?', 'options' => [['text' => 'Paris', 'correct' => 1], ['text' => 'Rome']]])->assertRedirect();
    $post(['type' => 'true_false', 'text' => 'Sky is blue', 'correct' => 'true'])->assertRedirect();
    $post(['type' => 'fill_blank', 'text' => 'The ___ is red.', 'blanks' => ["apple\napples"]])->assertRedirect();
    expect($this->course->questions()->count())->toBe(3)
        ->and($this->course->questions()->reorder()->latest('id')->first()->blankAnswers()->pluck('answer_text')->all())->toBe(['apple', 'apples']);

    $post(['type' => 'mcq', 'text' => 'X', 'options' => [['text' => 'only', 'correct' => 1]]])->assertSessionHasErrors('options');
    $post(['type' => 'mcq', 'text' => 'X', 'options' => [['text' => 'a', 'correct' => 1], ['text' => 'b', 'correct' => 1]]])->assertSessionHasErrors('options');
    $post(['type' => 'mcq', 'text' => 'X', 'allow_multiple' => 1, 'options' => [['text' => 'a', 'correct' => 1], ['text' => 'b', 'correct' => 1]]])->assertRedirect();
    $post(['type' => 'fill_blank', 'text' => 'No blank here', 'blanks' => ['x']])->assertSessionHasErrors('text');
    $post(['type' => 'fill_blank', 'text' => 'A ___ and ___', 'blanks' => ['cat']])->assertSessionHasErrors('blanks');
    $post(['type' => 'fill_blank', 'text' => 'A ___', 'blanks' => ["  \n "]])->assertSessionHasErrors('blanks.0');
});

it('soft-deletes used questions and hard-deletes unused ones', function () {
    $used = Question::factory()->for($this->course)->trueFalse()->create();
    $unused = Question::factory()->for($this->course)->trueFalse()->create();
    QuizAnswer::factory()->create(['question_id' => $used->id]);
    $this->actingAs($this->admin)->delete(route('admin.questions.destroy', $used))->assertRedirect();
    $this->actingAs($this->admin)->delete(route('admin.questions.destroy', $unused))->assertRedirect();
    expect(Question::withTrashed()->find($used->id)?->trashed())->toBeTrue()
        ->and(Question::withTrashed()->find($unused->id))->toBeNull();
});

it('reorders questions and forbids other departments and unassigned faculty', function () {
    [$a, $b] = Question::factory()->for($this->course)->trueFalse()->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $this->actingAs($this->admin)->post(route('admin.courses.questions.reorder', $this->course), ['question_ids' => [$b->id, $a->id]])->assertRedirect();
    expect($this->course->questions()->pluck('id')->all())->toBe([$b->id, $a->id]);
    $this->actingAs($this->admin)->post(route('admin.courses.questions.reorder', $this->course), ['question_ids' => [$b->id]])->assertStatus(422);
    $other = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($other)->get(route('admin.courses.quiz.edit', $this->course))->assertForbidden();
    $this->actingAs(User::factory()->faculty($this->course->department)->create())->post(route('admin.courses.questions.store', $this->course), ['type' => 'true_false', 'text' => 'x', 'correct' => 'true', 'marks' => 1])->assertForbidden();
});

it('renders the builder, the question form and the course page warning', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))
        ->assertOk()->assertSee('No quiz yet:')->assertSee(route('admin.courses.quiz.edit', $this->course));
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.edit', $this->course))
        ->assertOk()->assertSee('No questions yet')->assertSee("Students can't finish this course until the quiz has questions.", false);

    Question::factory()->for($this->course)->mcq(['Paris' => true, 'Rome' => false])->create(['position' => 1, 'text' => 'Capital of France?']);
    Question::factory()->for($this->course)->trueFalse(false)->create(['position' => 2]);
    $fill = Question::factory()->for($this->course)->fillBlank('The ___ is red.', [['apple', 'apples']])->create(['position' => 3, 'marks' => 2]);
    $this->course->update(['questions_per_attempt' => 2]);

    $this->actingAs($this->admin)->get(route('admin.courses.quiz.edit', $this->course))
        ->assertOk()->assertSee('Capital of France?')->assertSee('Answer:')->assertSee('apple, apples')
        ->assertSee('Students get 2 of 3 questions')->assertDontSee('No questions yet');
    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))->assertOk()->assertDontSee('No quiz yet:');
    $this->actingAs($this->admin)->get(route('admin.courses.questions.create', $this->course))->assertOk()->assertSee('Save question');
    $this->actingAs($this->admin)->get(route('admin.questions.edit', $fill))->assertOk()->assertSee('The ___ is red.');
});

it('replaces options and answers when a question changes type', function () {
    $q = Question::factory()->for($this->course)->fillBlank('A ___', [['cat']], 0.5)->create();
    $this->actingAs($this->admin)->put(route('admin.questions.update', $q), [
        'type' => 'true_false', 'text' => 'Cats purr', 'correct' => 'false', 'marks' => 3, 'numeric_tolerance' => 1,
    ])->assertRedirect(route('admin.courses.quiz.edit', $this->course));
    $q->refresh();
    expect($q->type->value)->toBe('true_false')->and($q->marks)->toBe(3)->and($q->numeric_tolerance)->toBeNull()
        ->and($q->blankAnswers()->count())->toBe(0)
        ->and($q->options()->get(['text', 'is_correct', 'position'])->toArray())->toBe([
            ['text' => 'True', 'is_correct' => false, 'position' => 1],
            ['text' => 'False', 'is_correct' => true, 'position' => 2],
        ]);

    $this->actingAs($this->admin)->put(route('admin.questions.update', $q), [
        'type' => 'fill_blank', 'text' => 'Use ___ and ___', 'marks' => 1, 'blanks' => ["  Cat \ncat.\nkitten", '10'], 'numeric_tolerance' => '0.5',
    ])->assertRedirect();
    $q->refresh();
    expect($q->options()->count())->toBe(0)->and((float) $q->numeric_tolerance)->toBe(0.5)
        ->and($q->toSnapshot()['blanks'])->toBe([['Cat', 'kitten'], ['10']]);
});

it('requires a correct option and keeps the multiple-answer toggle off after a failed save', function () {
    $this->actingAs($this->admin)->post(route('admin.courses.questions.store', $this->course), [
        'type' => 'mcq', 'text' => 'Pick', 'marks' => 1, 'allow_multiple' => '0', 'options' => [['text' => 'a'], ['text' => 'b']],
    ])->assertSessionHasErrors('options');
    $this->actingAs($this->admin)->post(route('admin.courses.questions.store', $this->course), [
        'type' => 'mcq', 'text' => 'Pick', 'marks' => 1, 'allow_multiple' => '1', 'options' => [['text' => 'a'], ['text' => 'b']],
    ])->assertSessionHasErrors('options');

    $q = Question::factory()->for($this->course)->mcq(['a' => true, 'b' => true], true)->create();
    $edit = route('admin.questions.edit', $q);
    $q2 = chr(92).'u0022'; // @js() writes a double quote as backslash-u0022
    [$off, $on] = ["allowMultiple{$q2}:false", "allowMultiple{$q2}:true"];
    // The toggle is switched off (nothing sent for it) and another field is invalid.
    $this->actingAs($this->admin)->from($edit)->followingRedirects()->put(route('admin.questions.update', $q), [
        'type' => 'mcq', 'text' => 'Pick', 'marks' => 0,
        'options' => [['text' => 'a', 'correct' => 1], ['text' => 'b']],
    ])->assertOk()->assertSee($off, false)->assertDontSee($on, false);
    expect($q->fresh()->allow_multiple)->toBeTrue();

    $this->actingAs($this->admin)->put(route('admin.questions.update', $q), [
        'type' => 'mcq', 'text' => 'Pick', 'marks' => 1, 'allow_multiple' => '0',
        'options' => [['text' => 'a', 'correct' => 1], ['text' => 'b']],
    ])->assertSessionHasNoErrors();
    expect($q->fresh()->allow_multiple)->toBeFalse();
    $this->actingAs($this->admin)->get($edit)->assertSee($off, false);
});

it('forbids another department\'s admin on the shallow question routes', function () {
    $q = Question::factory()->for($this->course)->trueFalse()->create();
    $other = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($other)->get(route('admin.questions.edit', $q))->assertForbidden();
    $this->actingAs($other)->put(route('admin.questions.update', $q), ['type' => 'true_false', 'text' => 'Hijacked', 'correct' => 'true', 'marks' => 1])->assertForbidden();
    $this->actingAs($other)->delete(route('admin.questions.destroy', $q))->assertForbidden();
    expect($q->fresh())->not->toBeNull()->text->not->toBe('Hijacked');
});
