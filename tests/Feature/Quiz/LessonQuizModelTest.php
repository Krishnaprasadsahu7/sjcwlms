<?php

use App\Enums\ShowAnswers;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizReset;
use App\Models\Question;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\DashboardStats;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\Quiz\QuizRegrader;
use App\Services\Quiz\QuizUnavailableException;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    $this->course = Course::factory()->published()->create(['pass_percent' => 50]);
    $this->lesson = Lesson::factory()->for($this->course)->create(['position' => 1, 'title' => 'Cells']);
    $this->courseQ = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->lessonQ = Question::factory()->inLesson($this->lesson)->fillBlank('The ___ is red.', [['apple']])->create(['position' => 1]);
    $this->enrollment = Enrollment::factory()->for($this->course)->create(['completed_lessons_at' => now()]);
    $this->svc = app(QuizAttempts::class);
    $this->quiz = QuizDefinition::forLesson($this->lesson);

    $this->completeLesson = fn () => LessonProgress::factory()->create([
        'enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->lesson->id, 'completed_at' => now(),
    ]);
    $this->takeLessonQuiz = function (string $answer = 'apple'): QuizAttempt {
        $attempt = $this->svc->start($this->enrollment->fresh(), now(), $this->quiz);

        return $this->svc->submit($attempt, [$this->lessonQ->id => [$answer]], now());
    };
});

it('keeps lesson questions out of the course quiz', function () {
    expect($this->course->questions()->pluck('id')->all())->toBe([$this->courseQ->id])
        ->and($this->course->loadCount('questions')->questions_count)->toBe(1)
        ->and($this->lesson->questions()->pluck('id')->all())->toBe([$this->lessonQ->id]);
});

it('has a lesson quiz only while it has a question that is not deleted', function () {
    expect($this->lesson->hasQuiz())->toBeTrue();
    $this->lessonQ->delete();
    expect($this->lesson->hasQuiz())->toBeFalse();
});

it('orders lesson questions by position', function () {
    $first = Question::factory()->inLesson($this->lesson)->trueFalse()->create(['position' => 0]);
    expect($this->lesson->questions()->pluck('id')->all())->toBe([$first->id, $this->lessonQ->id]);
});

it('keeps a lesson attempt out of the course attempts, the score of record and passed_at', function () {
    ($this->completeLesson)();
    $a = ($this->takeLessonQuiz)();
    $e = $this->enrollment->fresh();

    expect($a->passed)->toBeTrue()->and($a->lesson_id)->toBe($this->lesson->id)
        ->and($e->passed_at)->toBeNull()
        ->and($e->attempts()->count())->toBe(0)
        ->and($e->currentAttempts()->count())->toBe(0)
        ->and($e->firstPassingAttempt())->toBeNull()
        ->and($e->passingAttempt)->toBeNull()
        ->and($e->lessonAttempts($this->lesson)->pluck('id')->all())->toBe([$a->id])
        ->and(Enrollment::whereKey($e->id)->withCount('currentAttempts')->first()->current_attempts_count)->toBe(0)
        ->and(Enrollment::whereKey($e->id)->whereHas('currentAttempts')->exists())->toBeFalse()
        ->and(DashboardStats::passRate(QuizAttempt::query()))->toBeNull();
});

it('does not count lesson attempts as course quiz attempts used', function () {
    $this->course->update(['max_attempts' => 1, 'cooldown_hours' => 5]);
    ($this->completeLesson)();
    ($this->takeLessonQuiz)();

    $av = $this->svc->availability($this->enrollment->fresh(), now());
    expect($av->attemptsUsed)->toBe(0)->and($av->canStart)->toBeTrue();
});

it('does not resume an open lesson attempt as the course quiz, or the other way round', function () {
    ($this->completeLesson)();
    $lessonAttempt = $this->svc->start($this->enrollment, now(), $this->quiz);
    $courseAttempt = $this->svc->start($this->enrollment->fresh(), now());

    expect($courseAttempt->id)->not->toBe($lessonAttempt->id)
        ->and($courseAttempt->lesson_id)->toBeNull()
        ->and(collect($courseAttempt->questions_snapshot)->pluck('id')->all())->toBe([$this->courseQ->id])
        ->and($this->svc->start($this->enrollment->fresh(), now(), $this->quiz)->id)->toBe($lessonAttempt->id);
});

it('builds definitions from the course or the lesson settings', function () {
    $this->course->update(['max_attempts' => 9, 'show_answers' => ShowAnswers::Never]);
    $this->lesson->update([
        'quiz_pass_percent' => 80, 'quiz_questions_per_attempt' => 3, 'quiz_shuffle' => true,
        'quiz_time_limit_minutes' => 4, 'quiz_max_attempts' => 2, 'quiz_cooldown_hours' => 1,
        'quiz_show_answers' => 'after_attempt',
    ]);
    $lesson = QuizDefinition::forLesson($this->lesson->fresh());
    $course = QuizDefinition::forCourse($this->course->fresh());

    expect([$lesson->isLesson(), $lesson->passPercent(), $lesson->questionsPerAttempt(), $lesson->shuffle(), $lesson->timeLimitMinutes(), $lesson->maxAttempts(), $lesson->cooldownHours(), $lesson->showAnswers(), $lesson->title()])
        ->toBe([true, 80, 3, true, 4, 2, 1, ShowAnswers::AfterAttempt, 'Cells'])
        ->and([$course->isLesson(), $course->passPercent(), $course->questionsPerAttempt(), $course->shuffle(), $course->timeLimitMinutes(), $course->maxAttempts(), $course->cooldownHours(), $course->showAnswers(), $course->title()])
        ->toBe([false, 50, null, false, null, 9, null, ShowAnswers::Never, 'Course quiz']);
});

it('falls back to the course pass percent and default answer visibility', function () {
    $quiz = QuizDefinition::forLesson($this->lesson->fresh());
    expect($quiz->passPercent())->toBe(50)->and($quiz->showAnswers())->toBe(ShowAnswers::AfterPass)
        ->and($this->lesson->fresh())->quiz_gates_next->toBeFalse()->quiz_required_for_certificate->toBeFalse();
});

it('unlocks a lesson quiz only once the lesson is complete', function () {
    $av = $this->svc->availability($this->enrollment, now(), $this->quiz);
    expect($av->reason)->toBe('lesson_incomplete')->and($av->message())->toBe('Finish this lesson to unlock its quiz.');
    expect(fn () => $this->svc->start($this->enrollment, now(), $this->quiz))->toThrow(QuizUnavailableException::class);

    $progress = LessonProgress::factory()->create([
        'enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->lesson->id, 'completed_at' => null,
    ]);
    expect($this->svc->availability($this->enrollment, now(), $this->quiz)->reason)->toBe('lesson_incomplete');

    $progress->update(['completed_at' => now()]);
    // The course itself need not be complete.
    $this->enrollment->update(['completed_lessons_at' => null]);
    expect($this->svc->availability($this->enrollment, now(), $this->quiz)->canStart)->toBeTrue();
});

it('applies the lesson settings to its attempts and limits', function () {
    $this->lesson->update(['quiz_pass_percent' => 90, 'quiz_time_limit_minutes' => 3, 'quiz_max_attempts' => 1]);
    ($this->completeLesson)();
    $this->quiz = QuizDefinition::forLesson($this->lesson->fresh());
    $a = $this->svc->start($this->enrollment, now(), $this->quiz);

    expect($a->pass_percent)->toBe(90)->and($a->expires_at->equalTo(now()->addMinutes(3)))->toBeTrue();
    $this->svc->submit($a, [], now());
    expect($this->svc->availability($this->enrollment->fresh(), now(), $this->quiz)->reason)->toBe('max_attempts');
});

it('reports a lesson quiz as passed once it has a passing attempt', function () {
    ($this->completeLesson)();
    ($this->takeLessonQuiz)();
    expect($this->svc->availability($this->enrollment->fresh(), now(), $this->quiz)->reason)->toBe('passed');
});

it('refuses a quiz of a lesson from another course', function () {
    $other = QuizDefinition::forLesson(Lesson::factory()->create());
    $this->svc->availability($this->enrollment, now(), $other);
})->throws(InvalidArgumentException::class);

it('snapshots, grades and regrades a lesson attempt like a course attempt', function () {
    ($this->completeLesson)();
    $a = ($this->takeLessonQuiz)('cherry');

    expect($a)->marks_obtained->toBe(0)->marks_total->toBe(1)->passed->toBeFalse()
        ->and($a->questions_snapshot[0]['blanks'])->toBe([['apple']])
        ->and($a->definition()->lesson->is($this->lesson))->toBeTrue();

    $result = app(QuizRegrader::class)->accept($this->lessonQ, 0, 'cherry');
    expect($result)->toMatchArray(['attempts' => 1, 'students_passed' => 0])
        ->and($a->fresh())->marks_obtained->toBe(1)->percent->toBe(100)->passed->toBeTrue()
        ->and($this->enrollment->fresh()->passed_at)->toBeNull();
});

it('gives a course attempt a course definition', function () {
    $a = $this->svc->start($this->enrollment, now());
    expect($a->definition()->isLesson())->toBeFalse();
});

it('counts lesson attempts after both the lesson reset and the enrolment reset', function () {
    $make = fn (int $daysAgo) => QuizAttempt::factory()->for($this->enrollment)->create([
        'lesson_id' => $this->lesson->id, 'started_at' => now()->subDays($daysAgo), 'submitted_at' => now()->subDays($daysAgo),
    ]);
    [$old, $middle, $new] = [$make(9), $make(5), $make(1)];
    $other = Lesson::factory()->for($this->course)->create(['position' => 2]);
    $otherAttempt = QuizAttempt::factory()->for($this->enrollment)->create(['lesson_id' => $other->id, 'started_at' => now()->subDays(9)]);

    LessonQuizReset::create([
        'enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->lesson->id,
        'reset_at' => now()->subDays(7), 'reset_by' => User::factory()->create()->id,
    ]);
    expect($this->enrollment->lessonAttempts($this->lesson)->pluck('id')->all())->toBe([$middle->id, $new->id])
        ->and($this->enrollment->lessonAttempts($other)->pluck('id')->all())->toBe([$otherAttempt->id]);

    $this->enrollment->update(['attempts_reset_at' => now()->subDays(3)]);
    expect($this->enrollment->lessonAttempts($this->lesson)->pluck('id')->all())->toBe([$new->id]);
});

it('finalises an abandoned expired lesson attempt', function () {
    $this->lesson->update(['quiz_time_limit_minutes' => 5]);
    ($this->completeLesson)();
    $a = $this->svc->start($this->enrollment, now(), QuizDefinition::forLesson($this->lesson->fresh()));

    $this->svc->finalizeExpired($this->enrollment, now()->addMinutes(6));
    expect($a->fresh()->submitted_at)->not->toBeNull();
});

it('closes open lesson attempts on an enrolment reset', function () {
    ($this->completeLesson)();
    $a = $this->svc->start($this->enrollment, now(), $this->quiz);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.enrollments.reset', $this->enrollment))->assertRedirect();

    expect($a->fresh()->submitted_at)->not->toBeNull();
});

it('keeps lesson attempts and answers off the course quiz results page', function () {
    ($this->completeLesson)();
    ($this->takeLessonQuiz)('cherry');

    $response = $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.courses.quiz.results', $this->course))->assertOk();

    expect($response->viewData('summary')['attempts'])->toBe(0)
        ->and($response->viewData('attempts')->total())->toBe(0)
        ->and($response->viewData('reviewCount'))->toBe(0);
});

it('numbers attempts per quiz on the student and staff pages', function () {
    ($this->completeLesson)();
    $this->svc->submit($this->svc->start($this->enrollment, now()), [], now());
    $lessonAttempt = ($this->takeLessonQuiz)('cherry');

    $this->actingAs($this->enrollment->user)->get(route('student.quiz.result', $lessonAttempt))
        ->assertOk()->assertViewHas('number', 1);
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.quiz-attempts.show', $lessonAttempt))
        ->assertOk()->assertViewHas('number', 1)
        ->assertViewHas('acceptable', fn ($ids) => $ids->has($this->lessonQ->id));
});

it('hides lesson quiz answers by the lesson rule, not the course pass', function () {
    ($this->completeLesson)();
    $this->enrollment->update(['passed_at' => now()]);
    $failed = ($this->takeLessonQuiz)('cherry');

    $this->actingAs($this->enrollment->user)->get(route('student.quiz.result', $failed))
        ->assertOk()->assertViewHas('showAnswers', false)->assertDontSee('apple');

    $passed = ($this->takeLessonQuiz)('apple');
    $this->actingAs($this->enrollment->user)->get(route('student.quiz.result', $passed))
        ->assertOk()->assertViewHas('showAnswers', true);
});

it('deletes a lesson with its questions and attempts and leaves the course quiz alone', function () {
    ($this->completeLesson)();
    $lessonAttempt = ($this->takeLessonQuiz)();
    $courseAttempt = $this->svc->start($this->enrollment->fresh(), now());
    LessonQuizReset::create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->lesson->id, 'reset_at' => now()]);

    $this->lesson->delete();

    expect(Question::withTrashed()->pluck('id')->all())->toBe([$this->courseQ->id])
        ->and(QuizAttempt::pluck('id')->all())->toBe([$courseAttempt->id])
        ->and(QuizAnswer::where('quiz_attempt_id', $lessonAttempt->id)->count())->toBe(0)
        ->and(LessonQuizReset::count())->toBe(0);
});

it('leaves existing rows as course quiz rows: lesson_id is nullable with no default', function (string $table) {
    $column = collect(Schema::getColumns($table))->firstWhere('name', 'lesson_id');

    expect($column['nullable'])->toBeTrue()->and($column['default'])->toBeIn([null, 'NULL']);
})->with(['questions', 'quiz_attempts']);
