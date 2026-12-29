<?php

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizReset;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Quiz\LessonGates;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\WatchTracker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    Notification::fake();
    config(['certificates.compress' => false]);
    $this->travelTo(Carbon::parse('2026-12-28 10:00'));

    $this->dept = Department::factory()->create(['code' => 'LRES']);
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->dept->update(['default_template_id' => $t->id]);
    $this->course = Course::factory()->for($this->dept)->published()->create(['pass_percent' => 50]);
    $this->l1 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 1, 'title' => 'Cells', 'quiz_max_attempts' => 1]);
    $this->l2 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 2, 'title' => 'Tissues']);
    $this->l3 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 3, 'title' => 'Organs']);
    $this->courseQ = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->lessonQ = Question::factory()->inLesson($this->l1)->fillBlank('Cells have a ___.', [['nucleus']])->create(['position' => 1]);

    $this->admin = User::factory()->deptAdmin($this->dept)->create();
    $this->faculty = User::factory()->faculty($this->dept)->create();
    $this->course->faculty()->attach($this->faculty);
    $this->student = User::factory()->create(['name' => 'Asha Student']);
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
    $this->svc = app(QuizAttempts::class);

    $this->e = fn () => $this->enrollment->fresh();
    $this->complete = function (Lesson ...$lessons) {
        foreach ($lessons as $l) {
            LessonProgress::updateOrCreate(
                ['enrollment_id' => $this->enrollment->id, 'lesson_id' => $l->id],
                ['watched_intervals' => [], 'completed_at' => now()],
            );
        }
        app(WatchTracker::class)->refreshCourseCompletion(($this->e)());
    };
    // Completes the lessons as if the lesson quiz was added afterwards: completion otherwise waits for it,
    // and the course quiz with it.
    $this->completeBeforeQuiz = function (Lesson ...$lessons) {
        $this->lessonQ->delete();
        ($this->complete)(...$lessons);
        $this->lessonQ->restore();
    };
    $this->startLesson = fn () => $this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($this->l1->fresh()));
    $this->text = fn (QuizAttempt $a, string $answer) => [$a->questions_snapshot[0]['id'] => [$answer]];
    $this->takeLesson = function (string $answer = 'nucleus') {
        $a = ($this->startLesson)();

        return $this->svc->submit($a, ($this->text)($a, $answer), now());
    };
    $this->takeCourse = function () {
        $a = $this->svc->start(($this->e)(), now());
        $true = collect($a->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id'];

        return $this->svc->submit($a, [$a->questions_snapshot[0]['id'] => [$true]], now());
    };
    $this->reset = function (?User $as = null) {
        $this->travel(1)->minutes();

        return $this->actingAs($as ?? $this->admin)->post(route('admin.lessons.quiz.reset', [$this->l1, $this->enrollment]));
    };
});

it('lists only that lesson\'s attempts, and the course results page only course attempts', function () {
    ($this->completeBeforeQuiz)($this->l1, $this->l2, $this->l3);
    $lesson = ($this->takeLesson)('wrongcellanswer');
    $course = ($this->takeCourse)();

    $this->actingAs($this->faculty)->get(route('admin.lessons.quiz.results', $this->l1))->assertOk()
        ->assertSee('Quiz results · Cells')
        ->assertSee(route('admin.quiz-attempts.show', $lesson))
        ->assertDontSee(route('admin.quiz-attempts.show', $course))
        ->assertSee('wrongcellanswer')
        ->assertViewHas('summary', fn ($s) => $s['attempts'] === 1 && $s['passed'] === 0);

    $this->actingAs($this->faculty)->get(route('admin.courses.quiz.results', $this->course))->assertOk()
        ->assertSee(route('admin.quiz-attempts.show', $course))
        ->assertDontSee(route('admin.quiz-attempts.show', $lesson))
        ->assertDontSee('wrongcellanswer')
        ->assertViewHas('summary', fn ($s) => $s['attempts'] === 1);

    $this->get(route('admin.lessons.quiz.edit', $this->l1))->assertSee(route('admin.lessons.quiz.results', $this->l1));
    $this->get(route('admin.quiz-attempts.show', $lesson))->assertOk()
        ->assertSee(route('admin.lessons.quiz.results', $this->l1))
        ->assertDontSee(route('admin.courses.quiz.results', $this->course));
});

it('regrades lesson attempts only on accept-answer, returns to the lesson results and runs the lesson pass', function () {
    $courseFill = Question::factory()->for($this->course)->fillBlank('Skin is a ___.', [['organ']])->create(['position' => 2]);
    ($this->completeBeforeQuiz)($this->l1, $this->l2, $this->l3);
    $lesson = ($this->takeLesson)('kernel');
    $a = $this->svc->start(($this->e)(), now());
    $true = collect($a->questions_snapshot)->firstWhere('id', $this->courseQ->id);
    $course = $this->svc->submit($a, [
        $this->courseQ->id => [collect($true['options'])->firstWhere('text', 'True')['id']],
        $courseFill->id => ['kernel'],
    ], now());
    expect($lesson->passed)->toBeFalse()->and($course->passed)->toBeTrue()->and(Certificate::count())->toBe(0);

    $this->actingAs($this->faculty)
        ->post(route('admin.questions.accept-answer', $this->lessonQ), ['blank_index' => 0, 'answer_text' => 'kernel'])
        ->assertRedirect(route('admin.lessons.quiz.results', [$this->l1, 'tab' => 'review']));

    expect($lesson->fresh()->passed)->toBeTrue()
        ->and($course->fresh()->percent)->toBe(50)
        ->and(Certificate::count())->toBe(1);
});

it('lets a department admin reset one student\'s lesson quiz, keeping history', function () {
    ($this->complete)($this->l1);
    $old = ($this->takeLesson)();
    ($this->complete)($this->l2, $this->l3);
    $course = ($this->takeCourse)();
    $certificate = Certificate::firstOrFail()->getAttributes();
    LessonProgress::where('lesson_id', $this->l3->id)->delete();
    expect($this->svc->availability(($this->e)(), now(), QuizDefinition::forLesson($this->l1->fresh()))->reason)->toBe('passed');

    $this->actingAs($this->admin)->get(route('admin.lessons.quiz.results', [$this->l1, 'tab' => 'students']))->assertOk()
        ->assertSee(route('admin.lessons.quiz.reset', [$this->l1, $this->enrollment]))
        ->assertSee('Reset this lesson quiz')->assertSee('data-confirm', false);

    ($this->reset)()->assertRedirect(route('admin.lessons.quiz.results', [$this->l1, 'tab' => 'students']))
        ->assertSessionHas('status');

    $row = LessonQuizReset::sole();
    expect($row->enrollment_id)->toBe($this->enrollment->id)->and($row->lesson_id)->toBe($this->l1->id)
        ->and($row->reset_by)->toBe($this->admin->id)->and($row->reset_at->equalTo(now()))->toBeTrue()
        ->and($old->fresh()->passed)->toBeTrue()
        ->and(($this->e)()->lessonAttempts($this->l1)->count())->toBe(0)
        ->and(($this->e)()->passed_at)->not->toBeNull()
        ->and(($this->e)()->completed_lessons_at)->not->toBeNull()
        ->and($course->fresh()->passed)->toBeTrue()
        ->and(Certificate::sole()->getAttributes())->toBe($certificate);

    // The gate is read live: an unfinished later lesson locks again, a finished one stays open.
    $gates = app(LessonGates::class);
    expect($gates->blockingLesson(($this->e)(), $this->l3)?->id)->toBe($this->l1->id)
        ->and($gates->blockingLesson(($this->e)(), $this->l2))->toBeNull();

    $log = AuditLog::where('action', 'lesson_quiz.reset')->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->details)->toEqual(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->l1->id, 'user_id' => $this->student->id]);

    // The one allowed attempt is free again.
    expect(($this->startLesson)()->id)->not->toBe($old->id);

    // A second reset moves the same row.
    ($this->reset)()->assertRedirect();
    expect(LessonQuizReset::sole()->reset_at->equalTo(now()))->toBeTrue()
        ->and(($this->e)()->lessonAttempts($this->l1)->count())->toBe(0);
});

it('refuses faculty, another department and students the reset, changing nothing', function () {
    ($this->complete)($this->l1);
    ($this->takeLesson)('wrong');

    $this->actingAs($this->faculty)->get(route('admin.lessons.quiz.results', [$this->l1, 'tab' => 'students']))->assertOk()
        ->assertSee('Asha Student')->assertDontSee('Reset this lesson quiz')
        ->assertDontSee(route('admin.lessons.quiz.reset', [$this->l1, $this->enrollment]));

    foreach ([$this->faculty, User::factory()->deptAdmin(Department::factory()->create())->create(), $this->student] as $user) {
        ($this->reset)($user)->assertForbidden();
    }

    expect(LessonQuizReset::count())->toBe(0)
        ->and(($this->e)()->lessonAttempts($this->l1)->count())->toBe(1)
        ->and(AuditLog::where('action', 'lesson_quiz.reset')->count())->toBe(0);
});

it('404s for an enrolment of another course', function () {
    $other = Enrollment::factory()->create();

    $this->actingAs($this->admin)->post(route('admin.lessons.quiz.reset', [$this->l1, $other]))->assertNotFound();

    expect(LessonQuizReset::count())->toBe(0);
});

it('closes an open attempt on reset without ever setting passed_at, and it cannot be submitted again', function () {
    ($this->complete)($this->l1, $this->l2, $this->l3);
    $open = ($this->startLesson)();
    $this->svc->saveDraft($open, ($this->text)($open, 'nucleus'), now());
    expect($open->expires_at)->toBeNull();

    ($this->reset)()->assertRedirect();

    $closed = $open->fresh();
    expect($closed->submitted_at)->not->toBeNull()
        ->and(($this->e)()->passed_at)->toBeNull()
        ->and(($this->e)()->lessonAttempts($this->l1)->count())->toBe(0);

    $this->actingAs($this->student)
        ->post(route('student.quiz.submit', $open), ['answers' => ($this->text)($open, 'changed')])
        ->assertRedirect(route('student.quiz.result', $open));
    expect($open->fresh()->getAttributes())->toBe($closed->getAttributes());
});

it('grants nothing when the reset closes an open attempt that would have passed', function (bool $courseFirst) {
    if ($courseFirst) {
        ($this->completeBeforeQuiz)($this->l1, $this->l2, $this->l3);
    } else {
        ($this->complete)($this->l1, $this->l2, $this->l3);
    }
    if ($courseFirst) {
        // Only the lesson quiz now stands between the student and the certificate.
        ($this->takeCourse)();
    }
    $open = ($this->startLesson)();
    $this->svc->saveDraft($open, ($this->text)($open, 'nucleus'), now());
    $completed = ($this->e)()->completed_lessons_at?->toDateTimeString();
    expect($completed === null)->toBe(! $courseFirst);

    ($this->reset)()->assertRedirect();

    expect($open->fresh()->passed)->toBeTrue()
        ->and(($this->e)()->completed_lessons_at?->toDateTimeString())->toBe($completed)
        ->and(Certificate::count())->toBe(0);
    $this->get(route('admin.lessons.quiz.results', [$this->l1, 'tab' => 'students']))->assertSee('Not passed');
})->with([
    'lesson quiz holding up completion' => [false],
    'course quiz passed before the lesson quiz was added' => [true],
]);

it('warns that deleting a lesson with a quiz deletes the quiz and its attempts', function () {
    $this->actingAs($this->faculty)->get(route('admin.courses.edit', $this->course))->assertOk()
        ->assertSee('data-confirm="Delete this lesson, every student&#039;s progress on it, its quiz questions and every student&#039;s attempts on them?"', false)
        // The two lessons without a quiz keep the short text.
        ->assertSee('data-confirm="Delete this lesson and every student&#039;s progress on it?"', false);
});

it('refuses to save or submit an open attempt older than the lesson quiz reset', function () {
    ($this->complete)($this->l1);
    $open = ($this->startLesson)();
    $this->travel(1)->minutes();
    LessonQuizReset::create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->l1->id, 'reset_at' => now()]);

    $this->svc->saveDraft($open, ($this->text)($open, 'nucleus'), now());
    $result = $this->svc->submit($open, ($this->text)($open, 'nucleus'), now());
    expect($result->submitted_at)->toBeNull()->and($result->passed)->toBeFalsy()
        ->and($open->answers()->whereNotNull('text_answers')->count())->toBe(0);

    $lesson = route('student.lessons.show', $this->l1);
    $this->actingAs($this->student)->post(route('student.quiz.submit', $open), ['answers' => ($this->text)($open, 'nucleus')])
        ->assertRedirect($lesson)->assertSessionHas('status');
    $this->get(route('student.quiz.attempt', $open))->assertRedirect($lesson);
    $this->get(route('student.quiz.result', $open))->assertRedirect(route('student.quiz.attempt', $open));
    $this->postJson(route('student.quiz.save', $open), ['answers' => []])->assertStatus(409);
    expect($open->fresh()->submitted_at)->toBeNull();
});

it('leaves course quiz attempts alone', function () {
    ($this->completeBeforeQuiz)($this->l1, $this->l2, $this->l3);
    $open = $this->svc->start(($this->e)(), now());

    ($this->reset)()->assertRedirect();

    expect($open->fresh()->submitted_at)->toBeNull()
        ->and(($this->e)()->currentAttempts()->pluck('id')->all())->toBe([$open->id])
        ->and(($this->takeCourse)()->id)->toBe($open->id);
});
