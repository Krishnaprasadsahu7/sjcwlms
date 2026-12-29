<?php

use App\Enums\ShowAnswers;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\User;

beforeEach(function () {
    $this->course = Course::factory()->published()->create(['pass_percent' => 55]);
    $this->lesson = Lesson::factory()->for($this->course)->create(['position' => 1, 'title' => 'Cells']);
    $this->faculty = User::factory()->faculty($this->course->department)->create();
    $this->course->faculty()->attach($this->faculty);
    $this->deptAdmin = User::factory()->deptAdmin($this->course->department)->create();
    $this->courseQ = Question::factory()->for($this->course)->trueFalse()->create(['position' => 1, 'text' => 'Course level statement']);
});

it('lets assigned faculty open the page, add, edit, reorder and delete lesson questions', function () {
    $this->actingAs($this->faculty);
    $page = route('admin.lessons.quiz.edit', $this->lesson);
    $this->get($page)->assertOk()->assertSee('Cells')->assertDontSee('Course level statement')
        ->assertSee(route('admin.lessons.questions.create', $this->lesson));
    $this->get(route('admin.lessons.questions.create', $this->lesson))->assertOk()
        ->assertSee(route('admin.lessons.questions.store', $this->lesson));

    foreach (['First lesson statement', 'Second lesson statement'] as $text) {
        $this->post(route('admin.lessons.questions.store', $this->lesson), ['type' => 'true_false', 'text' => $text, 'correct' => 'true', 'marks' => 2])
            ->assertRedirect($page);
    }
    [$a, $b] = $this->lesson->questions()->get();
    // Positions are per quiz: the course question does not push the lesson's numbering along.
    expect([$a->position, $b->position])->toBe([1, 2])
        ->and($a->course_id)->toBe($this->course->id)
        ->and($this->course->questions()->pluck('id')->all())->toBe([$this->courseQ->id])
        ->and(AuditLog::where('action', 'question.created')->latest('id')->first()->details['lesson_id'])->toBe($this->lesson->id);

    $this->get(route('admin.questions.edit', $a))->assertOk()->assertSee($page)
        ->assertDontSee(route('admin.courses.quiz.edit', $this->course));
    $this->put(route('admin.questions.update', $a), ['type' => 'true_false', 'text' => 'Changed statement', 'correct' => 'false', 'marks' => 3])
        ->assertRedirect($page);
    expect($a->fresh())->text->toBe('Changed statement')->lesson_id->toBe($this->lesson->id);

    $reorder = route('admin.lessons.questions.reorder', $this->lesson);
    $this->post($reorder, ['question_ids' => [$b->id, $a->id]])->assertRedirect($page);
    expect($this->lesson->questions()->pluck('id')->all())->toBe([$b->id, $a->id]);
    $this->post($reorder, ['question_ids' => [$b->id, $a->id, $this->courseQ->id]])->assertStatus(422);
    $this->post(route('admin.courses.questions.reorder', $this->course), ['question_ids' => [$this->courseQ->id, $a->id]])->assertStatus(422);

    $this->delete(route('admin.questions.destroy', $b))->assertRedirect($page);
    expect($this->lesson->questions()->pluck('id')->all())->toBe([$a->id]);
});

it('keeps the course quiz page to course questions and returns course questions there', function () {
    Question::factory()->inLesson($this->lesson)->trueFalse()->create(['position' => 1, 'text' => 'Lesson only statement']);
    $this->actingAs($this->faculty)->get(route('admin.courses.quiz.edit', $this->course))->assertOk()
        ->assertSee('Course level statement')->assertDontSee('Lesson only statement');
    $this->delete(route('admin.questions.destroy', $this->courseQ))->assertRedirect(route('admin.courses.quiz.edit', $this->course));
});

it('saves lesson quiz settings without touching the course and audits old and new values', function () {
    $this->actingAs($this->faculty)->put(route('admin.lessons.quiz.update', $this->lesson), [
        'pass_percent' => 70, 'questions_per_attempt' => 5, 'shuffle' => 1, 'time_limit_minutes' => 20,
        'max_attempts' => 3, 'cooldown_hours' => 24, 'show_answers' => 'after_attempt',
        // The switches are not settings: sending them here changes nothing.
        'quiz_gates_next' => 1, 'quiz_required_for_certificate' => 1,
    ])->assertRedirect(route('admin.lessons.quiz.edit', $this->lesson));

    expect($this->lesson->fresh())
        ->quiz_pass_percent->toBe(70)->quiz_questions_per_attempt->toBe(5)->quiz_shuffle->toBeTrue()
        ->quiz_time_limit_minutes->toBe(20)->quiz_max_attempts->toBe(3)->quiz_cooldown_hours->toBe(24)
        ->quiz_show_answers->toBe(ShowAnswers::AfterAttempt)
        ->quiz_gates_next->toBeFalse()->quiz_required_for_certificate->toBeFalse()
        ->and($this->course->fresh()->pass_percent)->toBe(55);
    $details = AuditLog::where('action', 'lesson_quiz.settings_updated')->sole()->details;
    expect($details['old']['quiz_pass_percent'])->toBeNull()->and($details['new']['quiz_pass_percent'])->toBe(70)
        ->and($details['old']['quiz_show_answers'])->toBe('after_pass')->and($details['new']['quiz_show_answers'])->toBe('after_attempt');
});

it('validates lesson settings like the course quiz settings', function () {
    $bad = ['pass_percent' => 0, 'questions_per_attempt' => 0, 'time_limit_minutes' => 601, 'max_attempts' => 101, 'cooldown_hours' => 721, 'show_answers' => 'always'];
    $this->actingAs($this->faculty)->put(route('admin.lessons.quiz.update', $this->lesson), $bad)
        ->assertSessionHasErrors(array_keys($bad));
    expect($this->lesson->fresh()->quiz_pass_percent)->toBeNull();
});

it('refuses a dept admin of another department', function () {
    $other = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($other)->get(route('admin.lessons.quiz.edit', $this->lesson))->assertForbidden();
    $this->put(route('admin.lessons.quiz.update', $this->lesson), ['show_answers' => 'never'])->assertForbidden();
    $this->get(route('admin.lessons.questions.create', $this->lesson))->assertForbidden();
    $this->post(route('admin.lessons.questions.store', $this->lesson), ['type' => 'true_false', 'text' => 'x', 'correct' => 'true', 'marks' => 1])->assertForbidden();
    $this->post(route('admin.lessons.questions.reorder', $this->lesson), ['question_ids' => []])->assertForbidden();
    expect($this->lesson->questions()->count())->toBe(0);
});

it('lists each lesson quiz on the course page, with no switch badges left', function () {
    $second = Lesson::factory()->for($this->course)->create(['position' => 2]);
    Question::factory()->inLesson($this->lesson)->trueFalse()->count(2)->create();
    // The old columns are no longer read, so even switched on they show nothing.
    $this->lesson->update(['quiz_gates_next' => true, 'quiz_required_for_certificate' => true]);

    $html = $this->actingAs($this->faculty)->get(route('admin.courses.edit', $this->course))->assertOk()
        ->assertSee(route('admin.lessons.quiz.edit', $this->lesson))->assertSee(route('admin.lessons.quiz.edit', $second))
        ->assertSee('Quiz: 2 questions')->assertSee('Add quiz')->getContent();
    expect($html)->not->toContain('Must pass to move on')->not->toContain('Needed for certificate');
});
