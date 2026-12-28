<?php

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
use App\Services\Certificates\CertificateIssuer;
use App\Services\LearnerReport;
use App\Services\Quiz\LessonGates;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\Quiz\QuizRegrader;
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

    $this->dept = Department::factory()->create(['code' => 'GATE']);
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->dept->update(['default_template_id' => $t->id]);
    $this->course = Course::factory()->for($this->dept)->published()->create(['pass_percent' => 50]);
    $this->l1 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 1, 'title' => 'Cells']);
    $this->l2 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 2, 'title' => 'Tissues']);
    $this->l3 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 3, 'title' => 'Organs']);
    $this->courseQ = Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
    $this->svc = app(QuizAttempts::class);
    $this->gates = app(LessonGates::class);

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
    $this->addQuiz = function (Lesson $l, bool $gates = false, bool $required = false): Question {
        $q = Question::factory()->inLesson($l)->trueFalse(true)->create(['position' => 1]);
        $l->update(['quiz_gates_next' => $gates, 'quiz_required_for_certificate' => $required]);

        return $q;
    };
    $this->answerTf = fn (QuizAttempt $a, bool $value) => [
        $a->questions_snapshot[0]['id'] => [collect($a->questions_snapshot[0]['options'])->firstWhere('text', $value ? 'True' : 'False')['id']],
    ];
    $this->takeLesson = function (Lesson $l, bool $pass = true): QuizAttempt {
        $a = $this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($l->fresh()));

        return $this->svc->submit($a, ($this->answerTf)($a, $pass), now());
    };
    $this->takeCourse = function (bool $pass = true): QuizAttempt {
        $a = $this->svc->start(($this->e)(), now());

        return $this->svc->submit($a, ($this->answerTf)($a, $pass), now());
    };
    $this->as = fn () => $this->actingAs($this->student);
});

it('shows the lesson quiz on a completed lesson and starts an attempt without sending answers', function () {
    $secret = Question::factory()->inLesson($this->l1)->fillBlank('Cells have a ___.', [['nucleussecret']])
        ->create(['position' => 1, 'explanation' => 'EXPLAINSECRET']);

    ($this->as)()->get(route('student.lessons.show', $this->l1))->assertOk()
        ->assertSee('Lesson quiz')->assertSee('Finish this lesson to unlock its quiz.')
        ->assertDontSee(route('student.lessons.quiz.start', $this->l1));

    ($this->as)()->post(route('student.lessons.read', $this->l1))->assertRedirect();
    $page = ($this->as)()->get(route('student.lessons.show', $this->l1))->assertOk()
        ->assertSee(route('student.lessons.quiz.start', $this->l1))->assertSee('Start quiz')->getContent();
    expect($page)->not->toContain('nucleussecret')->not->toContain('EXPLAINSECRET');

    $response = ($this->as)()->post(route('student.lessons.quiz.start', $this->l1));
    $attempt = QuizAttempt::sole();
    $response->assertRedirect(route('student.quiz.attempt', $attempt));
    expect($attempt->lesson_id)->toBe($this->l1->id);

    $html = ($this->as)()->get(route('student.quiz.attempt', $attempt))->assertOk()->assertSee('Cells')->getContent();
    expect($html)->not->toContain('nucleussecret')->not->toContain('EXPLAINSECRET');

    // Resume, not a second attempt.
    ($this->as)()->post(route('student.lessons.quiz.start', $this->l1))->assertRedirect(route('student.quiz.attempt', $attempt));
    expect(QuizAttempt::count())->toBe(1)->and($secret->exists)->toBeTrue();
});

it('refuses a lesson quiz start before the lesson is complete, back on the lesson page', function () {
    ($this->addQuiz)($this->l1);
    ($this->as)()->post(route('student.lessons.quiz.start', $this->l1))
        ->assertRedirect(route('student.lessons.show', $this->l1))
        ->assertSessionHas('status', 'Finish this lesson to unlock its quiz.');
    expect(QuizAttempt::count())->toBe(0);
});

it('locks later lessons behind a gating quiz until it is passed (show, progress, read)', function () {
    $video = Lesson::factory()->video(300)->for($this->course)->create(['position' => 4, 'title' => 'Systems']);
    ($this->addQuiz)($this->l2, gates: true);
    ($this->complete)($this->l1, $this->l2);
    $message = 'Pass the quiz in “Tissues” to unlock this lesson.';

    expect($this->gates->blockingLesson(($this->e)(), $this->l3)?->id)->toBe($this->l2->id)
        ->and($this->gates->blockingLesson(($this->e)(), $this->l2))->toBeNull()
        ->and($this->gates->blockingLesson(($this->e)(), $this->l1))->toBeNull();

    ($this->as)()->get(route('student.lessons.show', $this->l3))
        ->assertRedirect(route('student.courses.show', $this->course))->assertSessionHas('status', $message);
    ($this->as)()->post(route('student.lessons.read', $this->l3))
        ->assertRedirect(route('student.courses.show', $this->course))->assertSessionHas('status', $message);
    LessonProgress::create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $video->id, 'watched_intervals' => [], 'last_heartbeat_at' => now()->subMinute()]);
    ($this->as)()->postJson(route('student.lessons.progress', $video), ['intervals' => [[0, 20]]])
        ->assertStatus(423)->assertExactJson(['message' => 'Pass the quiz in “Tissues” to unlock this lesson.']);
    expect(LessonProgress::where('lesson_id', $this->l3->id)->exists())->toBeFalse()
        ->and((int) LessonProgress::where('lesson_id', $video->id)->value('watched_seconds'))->toBe(0);

    // A failed attempt keeps the lock; a pass opens it.
    ($this->takeLesson)($this->l2, false);
    ($this->as)()->get(route('student.lessons.show', $this->l3))->assertRedirect(route('student.courses.show', $this->course));
    ($this->takeLesson)($this->l2);
    ($this->as)()->get(route('student.lessons.show', $this->l3))->assertOk();
    ($this->as)()->post(route('student.lessons.read', $this->l3))->assertRedirect(route('student.lessons.show', $this->l3));
    ($this->as)()->postJson(route('student.lessons.progress', $video), ['intervals' => [[0, 20]]])->assertOk();
    expect($this->gates->blockingLesson(($this->e)(), $video))->toBeNull();
});

it('keeps a lesson open that was completed before the gate was switched on', function () {
    ($this->complete)($this->l1, $this->l2, $this->l3);
    $l4 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 4, 'title' => 'Systems']);
    ($this->addQuiz)($this->l2, gates: true);

    ($this->as)()->get(route('student.lessons.show', $this->l3))->assertOk();
    expect($this->gates->blockingLesson(($this->e)(), $this->l3))->toBeNull()
        ->and($this->gates->blockingLesson(($this->e)(), $l4)?->id)->toBe($this->l2->id);
    ($this->as)()->get(route('student.lessons.show', $l4))->assertRedirect(route('student.courses.show', $this->course));
});

it('keeps the course quiz locked by a gate on the last lesson after every lesson is complete', function () {
    ($this->addQuiz)($this->l3, gates: true);
    foreach ([$this->l1, $this->l2, $this->l3] as $l) {
        ($this->as)()->post(route('student.lessons.read', $l))->assertRedirect(route('student.lessons.show', $l));
    }
    ($this->as)()->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Pass the quiz in “Organs” to unlock the course quiz.');

    $e = ($this->e)();
    $av = $this->svc->availability($e, now());
    expect($e->completed_lessons_at)->toBeNull()
        ->and($this->gates->allGatesPassed($e))->toBeFalse()
        ->and($av->canStart)->toBeFalse()->and($av->reason)->toBe('lesson_quiz_required')
        ->and($av->message())->toBe('Pass the quiz in “Organs” to unlock the course quiz.');

    ($this->as)()->post(route('student.quiz.start', $this->course))
        ->assertRedirect(route('student.courses.show', $this->course))
        ->assertSessionHas('status', 'Pass the quiz in “Organs” to unlock the course quiz.');
    expect(QuizAttempt::whereNull('lesson_id')->count())->toBe(0);

    app(WatchTracker::class)->refreshCourseCompletion(($this->e)());
    expect(($this->e)()->completed_lessons_at)->toBeNull();

    // Passing the lesson quiz runs the completion check itself.
    ($this->takeLesson)($this->l3);
    expect(($this->e)()->completed_lessons_at)->not->toBeNull()
        ->and($this->svc->availability(($this->e)(), now())->canStart)->toBeTrue();
});

it('says to finish the lessons while the gating lesson itself is not complete', function () {
    ($this->addQuiz)($this->l3, gates: true);
    ($this->complete)($this->l1);
    expect($this->svc->availability(($this->e)(), now())->reason)->toBe('lessons_incomplete');
});

it('never re-locks the course quiz once it was unlocked', function () {
    ($this->complete)($this->l1, $this->l2, $this->l3);
    expect(($this->e)()->completed_lessons_at)->not->toBeNull();

    ($this->addQuiz)($this->l3, gates: true);
    expect($this->svc->availability(($this->e)(), now())->canStart)->toBeTrue();
    ($this->as)()->post(route('student.quiz.start', $this->course))->assertRedirect();
    expect(QuizAttempt::whereNull('lesson_id')->count())->toBe(1);
});

it('holds the certificate until a required lesson quiz is passed, then issues it with the course score', function () {
    ($this->addQuiz)($this->l2, required: true);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    $course = ($this->takeCourse)();

    $e = ($this->e)();
    expect($e->passed_at)->not->toBeNull()->and(Certificate::count())->toBe(0)
        ->and($this->gates->certificateQuizzesPassed($e))->toBeFalse()
        ->and(Enrollment::whereKey($e->id)->awaitingCertificate()->exists())->toBeFalse();
    ($this->as)()->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSeeText('Pass the quiz in “Tissues” to get your certificate.')
        ->assertDontSee('Certificate pending');
    expect(Certificate::count())->toBe(0);

    ($this->takeLesson)($this->l2, false);
    expect(Certificate::count())->toBe(0);
    ($this->takeLesson)($this->l2);
    $cert = Certificate::sole();
    expect($cert->quiz_attempt_id)->toBe($course->id)
        ->and($cert->data_snapshot['score_percent'])->toBe('100%');
});

it('never touches an issued certificate when the certificate rule is switched on later', function () {
    ($this->complete)($this->l1, $this->l2, $this->l3);
    ($this->takeCourse)();
    $cert = Certificate::sole();
    $before = $cert->getAttributes();

    $admin = User::factory()->deptAdmin($this->dept)->create();
    ($this->addQuiz)($this->l2);
    $this->actingAs($admin)->put(route('admin.lessons.quiz.rules', $this->l2), ['quiz_gates_next' => '1', 'quiz_required_for_certificate' => '1'])
        ->assertRedirect();
    app(CertificateIssuer::class)->issueIfEligible(($this->e)());

    expect($cert->fresh()->getAttributes())->toEqual($before)->and(Certificate::count())->toBe(1);
    ($this->as)()->get(route('student.courses.show', $this->course))->assertOk()->assertSee('Download certificate');
});

it('blocks nothing for a failed lesson quiz that neither gates nor is required', function () {
    ($this->addQuiz)($this->l1);
    ($this->complete)($this->l1);
    ($this->takeLesson)($this->l1, false);

    ($this->as)()->get(route('student.lessons.show', $this->l2))->assertOk();
    ($this->complete)($this->l2, $this->l3);
    expect(($this->e)()->completed_lessons_at)->not->toBeNull();
    ($this->takeCourse)();
    expect(Certificate::count())->toBe(1);
});

it('shows locks and lesson quiz status on the course page', function () {
    ($this->addQuiz)($this->l1);
    ($this->addQuiz)($this->l2, gates: true, required: true);
    ($this->complete)($this->l1, $this->l2);
    ($this->takeLesson)($this->l1);

    $html = ($this->as)()->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Quiz passed')
        ->assertSee('Must pass to move on')
        ->assertSee('Pass the quiz in “Tissues” to unlock')
        ->assertSee(route('student.lessons.show', $this->l2))
        ->getContent();
    expect($html)->not->toContain('href="'.route('student.lessons.show', $this->l3).'"');

    // The lesson page's list shows the lock too, and its Next button does not lead into the locked lesson.
    $lessonPage = ($this->as)()->get(route('student.lessons.show', $this->l2))->assertOk()->assertSee('Must pass to move on')->getContent();
    expect($lessonPage)->not->toContain('href="'.route('student.lessons.show', $this->l3).'"');
});

it('returns lesson attempts to the lesson: Try again starts the lesson quiz, back links go to the lesson', function () {
    ($this->addQuiz)($this->l1);
    ($this->complete)($this->l1);
    $a = ($this->takeLesson)($this->l1, false);

    ($this->as)()->get(route('student.quiz.result', $a))->assertOk()
        ->assertSee(route('student.lessons.quiz.start', $this->l1))
        ->assertSee(route('student.lessons.show', $this->l1))
        ->assertSee('Back to lesson')
        ->assertDontSee(route('student.quiz.start', $this->course));

    // A course attempt still goes back to the course.
    ($this->complete)($this->l2, $this->l3);
    $c = ($this->takeCourse)(false);
    ($this->as)()->get(route('student.quiz.result', $c))->assertOk()
        ->assertSee(route('student.quiz.start', $this->course))->assertSee('Back to course');
});

it('lets students who now qualify through when a department admin switches a rule off (this course only)', function () {
    $admin = User::factory()->deptAdmin($this->dept)->create();
    ($this->addQuiz)($this->l3, gates: true);
    ($this->addQuiz)($this->l2, required: true);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    expect(($this->e)()->completed_lessons_at)->toBeNull();

    // A second student, held only by the certificate rule.
    $other = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($other)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    // Another course's student who would be eligible is left alone.
    $elsewhere = Course::factory()->for($this->dept)->published()->create();
    $outside = Enrollment::factory()->for(User::factory()->create())->for($elsewhere)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($outside)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);

    $this->actingAs($admin)->put(route('admin.lessons.quiz.rules', $this->l3), ['quiz_gates_next' => '0', 'quiz_required_for_certificate' => '0'])->assertRedirect();
    expect(($this->e)()->completed_lessons_at)->not->toBeNull()->and(Certificate::count())->toBe(0);

    $this->actingAs($admin)->put(route('admin.lessons.quiz.rules', $this->l2), ['quiz_gates_next' => '0', 'quiz_required_for_certificate' => '0'])->assertRedirect();
    expect(Certificate::where('course_id', $this->course->id)->where('user_id', $other->user_id)->exists())->toBeTrue()
        ->and(Certificate::where('course_id', $elsewhere->id)->exists())->toBeFalse();
});

it('issues the certificate when accepting an answer makes a required lesson attempt pass', function () {
    $q = Question::factory()->inLesson($this->l2)->fillBlank('A group of cells is a ___.', [['tissue']])->create(['position' => 1]);
    $this->l2->fresh()->update(['quiz_required_for_certificate' => true]);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    $lessonAttempt = $this->svc->submit($this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($this->l2->fresh())), [$q->id => ['tisue']], now());
    $course = ($this->takeCourse)();
    expect($lessonAttempt->passed)->toBeFalse()->and(Certificate::count())->toBe(0);

    app(QuizRegrader::class)->accept($q, 0, 'tisue');

    expect($lessonAttempt->fresh()->passed)->toBeTrue()
        ->and(Certificate::sole()->quiz_attempt_id)->toBe($course->id);
});

it('keeps accept-answer on a course question away from lesson attempts, and the reverse', function () {
    $courseFill = Question::factory()->for($this->course)->fillBlank('Course ___.', [['alpha']])->create(['position' => 2]);
    $lessonFill = Question::factory()->inLesson($this->l1)->fillBlank('Lesson ___.', [['beta']])->create(['position' => 1]);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    $lessonAttempt = $this->svc->submit($this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($this->l1->fresh())), [$lessonFill->id => ['shared']], now());
    $courseAttempt = $this->svc->start(($this->e)(), now());
    $courseAttempt = $this->svc->submit($courseAttempt, [$courseFill->id => ['shared']], now());
    $lessonBefore = $lessonAttempt->fresh()->only(['marks_obtained', 'percent', 'passed', 'questions_snapshot']);
    $courseBefore = $courseAttempt->fresh()->only(['marks_obtained', 'percent', 'passed', 'questions_snapshot']);

    expect(app(QuizRegrader::class)->accept($courseFill, 0, 'shared')['attempts'])->toBe(1);
    expect($lessonAttempt->fresh()->only(['marks_obtained', 'percent', 'passed', 'questions_snapshot']))->toEqual($lessonBefore);

    $courseAfter = $courseAttempt->fresh()->only(['marks_obtained', 'percent', 'passed', 'questions_snapshot']);
    expect(app(QuizRegrader::class)->accept($lessonFill, 0, 'shared')['attempts'])->toBe(1);
    expect($courseAttempt->fresh()->only(['marks_obtained', 'percent', 'passed', 'questions_snapshot']))->toEqual($courseAfter)
        ->and($courseAfter)->not->toEqual($courseBefore)
        ->and($lessonAttempt->fresh()->passed)->toBeTrue();
});

it('never shows a pass or issues a certificate from a passing lesson attempt alone', function () {
    ($this->addQuiz)($this->l1, gates: true, required: true);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    ($this->takeLesson)($this->l1);

    $e = ($this->e)();
    $row = LearnerReport::forCourse($this->course)->rows()->first();
    expect($e->passed_at)->toBeNull()
        ->and(LearnerReport::quizStatus($row))->toBe('Not attempted')
        ->and(LearnerReport::forCourse($this->course)->rows(['quiz' => 'passed'])->count())->toBe(0)
        ->and(app(CertificateIssuer::class)->issueIfEligible($e))->toBeNull()
        ->and(Certificate::count())->toBe(0);
});

it('finalises an expired lesson attempt and lets a pass unlock the course quiz', function () {
    ($this->addQuiz)($this->l3, gates: true);
    $this->l3->update(['quiz_time_limit_minutes' => 1]);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    $a = $this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($this->l3->fresh()));
    $this->svc->saveDraft($a, ($this->answerTf)($a, true), now());

    $this->travel(5)->minutes();
    ($this->as)()->get(route('student.courses.show', $this->course))->assertOk();

    expect($a->fresh()->submitted_at)->not->toBeNull()->and($a->fresh()->passed)->toBeTrue()
        ->and(($this->e)()->completed_lessons_at)->not->toBeNull();
});

it('locks the notes PDF of a locked lesson for students', function () {
    Storage::disk('local')->put('lesson-notes/organs.pdf', '%PDF-notes');
    $this->l3->update(['notes_pdf_path' => 'lesson-notes/organs.pdf']);
    ($this->addQuiz)($this->l2, gates: true);
    ($this->complete)($this->l1, $this->l2);

    ($this->as)()->get(route('lessons.notes', $this->l3))->assertNotFound();
    ($this->takeLesson)($this->l2);
    ($this->as)()->get(route('lessons.notes', $this->l3))->assertOk();
});

it('does not promise a certificate after this cycle\'s certificate was revoked', function () {
    ($this->complete)($this->l1, $this->l2, $this->l3);
    ($this->takeCourse)();
    Certificate::sole()->update(['revoked_at' => now(), 'revoke_reason' => 'Test']);
    ($this->addQuiz)($this->l2, required: true);

    ($this->as)()->get(route('student.courses.show', $this->course))->assertOk()
        ->assertDontSeeText('to get your certificate');
});

it('counts a required lesson pass made before that lesson quiz was reset as missing', function () {
    ($this->addQuiz)($this->l2, required: true);
    ($this->complete)($this->l1, $this->l2, $this->l3);
    ($this->takeLesson)($this->l2);
    $this->enrollment->update(['passed_at' => now()]);
    expect(Enrollment::whereKey($this->enrollment->id)->awaitingCertificate()->exists())->toBeTrue();

    $this->travel(1)->minutes();
    LessonQuizReset::create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $this->l2->id, 'reset_at' => now()]);
    expect(Enrollment::whereKey($this->enrollment->id)->awaitingCertificate()->exists())->toBeFalse()
        ->and($this->gates->certificateQuizzesPassed(($this->e)()))->toBeFalse();
});

it('issues at most five certificates per rules change, and none without a template', function () {
    $admin = User::factory()->deptAdmin($this->dept)->create();
    ($this->addQuiz)($this->l2, required: true);
    $held = collect(range(1, 6))->map(function () {
        $e = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
        QuizAttempt::factory()->for($e)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);

        return $e;
    });

    $template = $this->dept->default_template_id;
    $this->dept->update(['default_template_id' => null]);
    $this->actingAs($admin)->put(route('admin.lessons.quiz.rules', $this->l2), ['quiz_gates_next' => '0', 'quiz_required_for_certificate' => '0'])
        ->assertRedirect(route('admin.lessons.quiz.edit', $this->l2));
    expect(Certificate::count())->toBe(0);

    $this->dept->update(['default_template_id' => $template]);
    $this->l2->fresh()->update(['quiz_required_for_certificate' => true]);
    $this->actingAs($admin)->put(route('admin.lessons.quiz.rules', $this->l2), ['quiz_gates_next' => '0', 'quiz_required_for_certificate' => '0'])
        ->assertRedirect(route('admin.lessons.quiz.edit', $this->l2));
    expect(Certificate::count())->toBe(5)
        ->and(Certificate::where('user_id', $held->last()->user_id)->exists())->toBeFalse();
});
