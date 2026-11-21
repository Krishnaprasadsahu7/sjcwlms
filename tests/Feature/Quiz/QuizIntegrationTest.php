<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\User;
use App\Services\Quiz\QuizAttempts;

it('shows quiz status in the learners report and export', function () {
    $course = Course::factory()->published()->create(['pass_percent' => 50]);
    $q = Question::factory()->for($course)->trueFalse(true)->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $passer = Enrollment::factory()->for(User::factory()->create(['name' => 'Passer']))->for($course)->create(['completed_lessons_at' => now()]);
    Enrollment::factory()->for(User::factory()->create(['name' => 'Newbie']))->for($course)->create();
    $svc = app(QuizAttempts::class);
    $a = $svc->start($passer, now());
    $svc->submit($a, [$q->id => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id']]], now());

    $this->actingAs($admin)->get(route('admin.courses.learners', $course))->assertSee('Passed 1/1 (100%)')->assertSee('Not attempted');
    $this->actingAs($admin)->get(route('admin.courses.learners', [$course, 'quiz' => 'passed']))->assertSee('Passer')->assertDontSee('Newbie');
    $this->actingAs($admin)->get(route('admin.courses.learners', [$course, 'quiz' => 'not_attempted']))->assertSee('Newbie')->assertDontSee('Passer');
    $this->actingAs($admin)->get(route('admin.courses.learners', [$course, 'quiz' => 'failed']))->assertDontSee('Passer')->assertDontSee('Newbie');
    $this->actingAs($admin)->get(route('admin.courses.learners', [$course, 'quiz' => 'bogus']))->assertSessionHasErrors('quiz');
    $this->actingAs($admin)->get(route('admin.courses.learners.export', $course))->assertOk();
});

it('counts quizzes passed on the student dashboard', function () {
    $s = User::factory()->create();
    Enrollment::factory()->for($s)->for(Course::factory()->published()->create())->create(['passed_at' => now(), 'completed_lessons_at' => now()]);
    $html = $this->actingAs($s)->get(route('student.dashboard'))->getContent();
    expect(preg_match('/>\s*1\s*<\/span>\s*<span[^>]*>\s*Quizzes passed\s*</', $html))->toBe(1);
});

it('seeds a sample quiz idempotently', function () {
    $this->seed();
    $this->seed();
    expect(Question::count())->toBe(4);
});

/** A timed attempt with passing drafts that the student walked away from, now past its grace period. */
function abandonedPassingAttempt(): array
{
    $course = Course::factory()->published()->create(['pass_percent' => 50, 'time_limit_minutes' => 5]);
    $q = Question::factory()->for($course)->trueFalse(true)->create();
    $admin = User::factory()->deptAdmin($course->department)->create();
    $e = Enrollment::factory()->for(User::factory()->create(['name' => 'Walker']))->for($course)->create(['completed_lessons_at' => now()]);
    $svc = app(QuizAttempts::class);
    $a = $svc->start($e, now());
    $svc->saveDraft($a, [$q->id => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id']]], now());
    test()->travel(10)->minutes();

    return [$course, $admin, $e, $a];
}

it('finalises abandoned timed attempts when staff open results or the learners report', function (string $page) {
    [$course, $admin, $e, $a] = abandonedPassingAttempt();
    $url = match ($page) {
        'results' => route('admin.courses.quiz.results', $course),
        'attempt' => route('admin.quiz-attempts.show', $a),
        'learners' => route('admin.courses.learners', $course),
        'learners-export' => route('admin.courses.learners.export', $course),
        'overview' => route('admin.learners.index'),
        'overview-export' => route('admin.learners.export'),
    };
    $this->actingAs($admin)->get($url)->assertOk();
    expect($a->fresh()->submitted_at?->equalTo($a->expires_at))->toBeTrue()
        ->and($a->fresh()->passed)->toBeTrue()
        ->and($e->fresh()->passed_at)->not->toBeNull();
})->with(['results', 'attempt', 'learners', 'learners-export', 'overview', 'overview-export']);

it('shows a finalised abandoned attempt as graded on staff results and as passed in the learners report', function () {
    [$course, $admin] = abandonedPassingAttempt();
    $this->actingAs($admin)->get(route('admin.courses.quiz.results', $course))->assertSee('Walker')->assertSee('100%');
    $this->actingAs($admin)->get(route('admin.courses.learners', [$course, 'quiz' => 'passed']))->assertSee('Walker')->assertSee('Passed 1/1 (100%)');
});
