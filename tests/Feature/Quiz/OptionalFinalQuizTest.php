<?php

use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeBand;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Quiz\QuizAttempts;
use App\Services\Quiz\QuizDefinition;
use App\Services\WatchTracker;
use App\Support\Certificates\DefaultLayout;
use App\Support\Certificates\FieldValues;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    Notification::fake();
    config(['certificates.compress' => false]);
    $this->travelTo(Carbon::parse('2026-12-29 10:00'));

    $this->dept = Department::factory()->create(['code' => 'OPTQ']);
    $t = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->dept->update(['default_template_id' => $t->id]);
    GradeBand::factory()->for($this->dept)->create(['min_percent' => 0, 'label' => 'C']);
    GradeBand::factory()->for($this->dept)->create(['min_percent' => 60, 'label' => 'B']);
    GradeBand::factory()->for($this->dept)->create(['min_percent' => 80, 'label' => 'A']);
    $this->course = Course::factory()->for($this->dept)->published()->create(['pass_percent' => 50]);
    $this->l1 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 1, 'title' => 'Cells']);
    $this->l2 = Lesson::factory()->textOnly()->for($this->course)->create(['position' => 2, 'title' => 'Tissues']);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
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
    // A lesson quiz of $count true/false questions worth $marks each (every lesson quiz is needed to complete the course).
    $this->addQuiz = function (Lesson $l, int $count = 1, int $marks = 1) {
        for ($i = 1; $i <= $count; $i++) {
            Question::factory()->inLesson($l)->trueFalse(true)->create(['position' => $i, 'marks' => $marks]);
        }
    };
    // Answers $right questions correctly and the rest wrongly.
    $this->takeLesson = function (Lesson $l, int $right): QuizAttempt {
        $a = $this->svc->start(($this->e)(), now(), QuizDefinition::forLesson($l->fresh()));
        $answers = [];
        foreach ($a->questions_snapshot as $i => $q) {
            $answers[$q['id']] = [collect($q['options'])->firstWhere('text', $i < $right ? 'True' : 'False')['id']];
        }

        return $this->svc->submit($a, $answers, now());
    };
    $this->switchOff = fn () => $this->course->forceFill(['final_quiz_required' => false])->save();
});

it('keeps the final quiz needed by default, so finishing lessons alone passes nothing', function () {
    $course = Course::factory()->for($this->dept)->create();
    expect($course->fresh()->final_quiz_required)->toBeTrue()
        ->and(Course::factory()->make()->requiresFinalQuiz())->toBeTrue();

    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    ($this->complete)($this->l1, $this->l2);

    expect(($this->e)()->completed_lessons_at)->not->toBeNull()
        ->and(($this->e)()->passed_at)->toBeNull()
        ->and(Certificate::count())->toBe(0)
        ->and($this->svc->availability(($this->e)(), now())->canStart)->toBeTrue();
});

it('lets only the dept admin and the super admin change the switch, audited', function () {
    $faculty = User::factory()->faculty($this->dept)->create();
    $this->course->faculty()->attach($faculty);

    $this->actingAs($faculty)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0])->assertForbidden();
    expect($this->course->fresh()->final_quiz_required)->toBeTrue();

    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0])
        ->assertRedirect(route('admin.courses.quiz.edit', $this->course));
    expect($this->course->fresh()->final_quiz_required)->toBeFalse();
    $log = AuditLog::where('action', 'quiz.final_required_changed')->sole();
    expect($log->details['old'])->toBe(['final_quiz_required' => true])->and($log->details['new'])->toBe(['final_quiz_required' => false]);

    $this->actingAs(User::factory()->superAdmin()->create())->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 1])->assertRedirect();
    expect($this->course->fresh()->final_quiz_required)->toBeTrue()
        ->and(AuditLog::where('action', 'quiz.final_required_changed')->count())->toBe(2);

    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 'maybe'])->assertSessionHasErrors('final_quiz_required');
});

it('shows the switch greyed out to faculty and as a form to the dept admin', function () {
    $faculty = User::factory()->faculty($this->dept)->create();
    $this->course->faculty()->attach($faculty);

    $this->actingAs($faculty)->get(route('admin.courses.quiz.edit', $this->course))->assertOk()
        ->assertSee('Final quiz needed to complete the course')->assertSee('Set by your department admin')
        ->assertDontSee(route('admin.courses.quiz.final', $this->course));
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.edit', $this->course))->assertOk()
        ->assertSee('Final quiz needed to complete the course')->assertSee(route('admin.courses.quiz.final', $this->course));
});

it('passes a student who finishes the lessons and every lesson quiz, scoring the lesson quizzes equally out of 100', function () {
    ($this->switchOff)();
    ($this->addQuiz)($this->l1, count: 4, marks: 2);
    ($this->addQuiz)($this->l2, count: 2, marks: 3);

    // Completion now waits for every lesson quiz too.
    ($this->complete)($this->l1, $this->l2);
    expect(($this->e)()->completed_lessons_at)->toBeNull()->and(($this->e)()->passed_at)->toBeNull();

    ($this->takeLesson)($this->l2, 2);
    expect(($this->e)()->passed_at)->toBeNull('the lesson 1 quiz is not passed yet');

    ($this->takeLesson)($this->l1, 1); // 2/8 fails and does not count
    ($this->takeLesson)($this->l1, 3); // 6/8 passes

    $e = ($this->e)();
    expect($e->passed_at?->toDateTimeString())->toBe('2026-12-29 10:00:00');
    $cert = Certificate::sole();
    expect($cert->quiz_attempt_id)->toBeNull()
        ->and($cert->enrollment_id)->toBe($e->id)
        ->and($cert->data_snapshot['score_marks'])->toBe('87.5 out of 100') // 6/8 and 6/6: (75% + 100%) / 2
        ->and($cert->data_snapshot['score_percent'])->toBe('87%')
        ->and($cert->data_snapshot['grade'])->toBe('A')
        ->and($cert->data_snapshot['completion_date'])->toBe('29 December 2026')
        ->and($e->certificates()->pluck('id')->all())->toBe([$cert->id])
        ->and($e->activeCertificate?->id)->toBe($cert->id);
});

it('passes on the last lesson when the lesson quizzes are already passed, and ignores later lesson passes', function () {
    ($this->switchOff)();
    ($this->addQuiz)($this->l1, count: 2);
    ($this->complete)($this->l1);
    ($this->takeLesson)($this->l1, 1);
    expect(($this->e)()->passed_at)->toBeNull();

    // Lesson 2 has no quiz yet: finishing it passes the course.
    ($this->complete)($this->l2);
    $passedAt = ($this->e)()->passed_at;
    expect($passedAt)->not->toBeNull()->and(Certificate::sole()->data_snapshot['score_marks'])->toBe('50 out of 100');

    // A lesson 2 quiz added and passed later changes neither the pass nor the certificate.
    ($this->addQuiz)($this->l2, count: 1);
    $this->travel(1)->hours();
    ($this->takeLesson)($this->l2, 1);
    expect(($this->e)()->passed_at->equalTo($passedAt))->toBeTrue()->and(Certificate::count())->toBe(1);
});

it('leaves the score out when the course has no quizzes at all', function () {
    ($this->switchOff)();
    ($this->complete)($this->l1, $this->l2);

    $snapshot = Certificate::sole()->data_snapshot;
    expect($snapshot['score_marks'])->toBe('')->and($snapshot['score_percent'])->toBe('')->and($snapshot['grade'])->toBe('');

    $marks = collect(DefaultLayout::elements())->firstWhere('type', 'sentence')['text'];
    expect(FieldValues::fill($marks, $snapshot))->toBe('This is to certify that '.$snapshot['student_name'].' has successfully completed '.$snapshot['course_title'].'.')
        ->and(FieldValues::fill('This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}.', $snapshot))
        ->toBe('This is to certify that '.$snapshot['student_name'].' has successfully completed '.$snapshot['course_title'].'.')
        // With a score the clause stays.
        ->and(FieldValues::fill($marks, ['score_marks' => '9 out of 10'] + $snapshot))->toContain('with a score of 9 out of 10 marks.');
});

it('refuses the course quiz start when no final quiz is needed', function () {
    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    ($this->switchOff)();
    ($this->complete)($this->l1); // not every lesson: not passed yet

    $this->actingAs($this->student)->post(route('student.quiz.start', $this->course))
        ->assertRedirect(route('student.courses.show', $this->course))
        ->assertSessionHas('status', 'No final quiz: finish all lessons to complete this course.');
    expect(QuizAttempt::count())->toBe(0)
        ->and($this->svc->availability(($this->e)(), now())->reason)->toBe('not_required');
});

it('shows the no-final-quiz line on the student course page, then the certificate', function () {
    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    ($this->switchOff)();

    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('No final quiz: finish all lessons to complete this course.')
        ->assertDontSee('Start quiz')->assertDontSee('Quiz coming soon');

    ($this->complete)($this->l1, $this->l2);
    $cert = Certificate::sole();
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Course complete')->assertSee(route('student.certificates.download', $cert))->assertDontSee('Start quiz');
});

it('tells the student which lesson quiz to pass once the lessons are done', function () {
    ($this->switchOff)();
    ($this->addQuiz)($this->l2);
    ($this->complete)($this->l1, $this->l2);

    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Pass the quiz in')->assertSee('Tissues');
});

it('catches up students who already finished when the switch is turned off', function () {
    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    ($this->addQuiz)($this->l1, count: 2);
    ($this->complete)($this->l1, $this->l2);
    ($this->takeLesson)($this->l1, 2);
    $other = Enrollment::factory()->for(User::factory())->for($this->course)->create(); // nothing done
    expect(($this->e)()->passed_at)->toBeNull();

    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0])->assertRedirect();

    expect(($this->e)()->passed_at)->not->toBeNull()
        ->and($other->fresh()->passed_at)->toBeNull()
        ->and(Certificate::sole()->data_snapshot['score_marks'])->toBe('100 out of 100');
});

it('keeps passed students and their certificates when the switch is turned back on', function () {
    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    ($this->switchOff)();
    ($this->complete)($this->l1, $this->l2);
    $cert = Certificate::sole();
    $late = Enrollment::factory()->for(User::factory())->for($this->course)->create();

    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 1])->assertRedirect();

    expect(($this->e)()->passed_at)->not->toBeNull()
        ->and($cert->fresh()->revoked_at)->toBeNull()
        ->and($this->svc->availability(($this->e)(), now())->reason)->toBe('passed');
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee(route('student.certificates.download', $cert));

    // Someone who had not finished must now pass the final quiz.
    foreach ([$this->l1, $this->l2] as $l) {
        LessonProgress::create(['enrollment_id' => $late->id, 'lesson_id' => $l->id, 'watched_intervals' => [], 'completed_at' => now()]);
    }
    app(WatchTracker::class)->refreshCourseCompletion($late->fresh());
    expect($late->fresh()->passed_at)->toBeNull()
        ->and($this->svc->availability($late->fresh(), now())->canStart)->toBeTrue();
});

it('verifies, lists, reissues and revokes a certificate without a quiz attempt', function () {
    ($this->switchOff)();
    ($this->addQuiz)($this->l1, count: 2);
    ($this->complete)($this->l1);
    ($this->takeLesson)($this->l1, 2);
    ($this->complete)($this->l2);
    $cert = Certificate::sole();

    $this->get(route('verify.show', $cert->verify_code))->assertOk()->assertSee($this->student->name)->assertSee($cert->number);
    $this->actingAs($this->admin)->get(route('admin.certificates.index'))->assertOk()->assertSee($cert->number);
    $this->actingAs($this->admin)->get(route('admin.certificates.show', $cert))->assertOk()->assertSee($cert->number);
    $this->actingAs($this->admin)->get(route('admin.courses.learners', $this->course))->assertOk()->assertSee($cert->number);
    $this->actingAs($this->student)->get(route('student.certificates.index'))->assertOk()->assertSee($cert->number);

    $this->actingAs($this->admin)->post(route('admin.certificates.reissue', $cert))->assertRedirect();
    $new = Certificate::active()->sole();
    expect($new->id)->not->toBe($cert->id)
        ->and($new->quiz_attempt_id)->toBeNull()
        ->and($new->enrollment_id)->toBe($this->enrollment->id)
        ->and($new->data_snapshot['score_marks'])->toBe('100 out of 100')
        ->and($cert->fresh()->replaced_by_id)->toBe($new->id)
        ->and(($this->e)()->certificates()->count())->toBe(2);

    $this->actingAs($this->admin)->post(route('admin.certificates.revoke', $new), ['reason' => 'Issued in error'])->assertRedirect();
    expect($new->fresh()->revoked_at)->not->toBeNull()->and(($this->e)()->activeCertificate)->toBeNull();
    $this->get(route('verify.show', $new->verify_code))->assertOk()->assertSee('Revoked on');
});

it('shows the lesson quiz card on the lesson edit page', function () {
    $this->actingAs($this->admin)->get(route('admin.lessons.edit', $this->l1))->assertOk()
        ->assertSee('Quiz for this lesson')->assertSee('Add quiz')->assertSee(route('admin.lessons.quiz.edit', $this->l1));

    ($this->addQuiz)($this->l1, count: 2);
    $this->actingAs($this->admin)->get(route('admin.lessons.edit', $this->l1))->assertOk()
        ->assertSee('Edit quiz (2 questions)')->assertSee(route('admin.lessons.quiz.edit', $this->l1))
        ->assertSee('must pass it to open the next lesson')->assertDontSee('Must pass for the certificate');
});

it('hides the no-quiz-yet warning when no final quiz is needed', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))->assertOk()->assertSee('No quiz yet');
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.edit', $this->course))->assertOk()->assertSee("Students can't finish this course until the quiz has questions.", false);

    ($this->switchOff)();
    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))->assertOk()->assertDontSee('No quiz yet');
    $this->actingAs($this->admin)->get(route('admin.courses.quiz.edit', $this->course))->assertOk()->assertDontSee("Students can't finish this course until the quiz has questions.", false);
});

it('closes the door on a course quiz attempt left open when the switch is turned off', function () {
    Question::factory()->for($this->course)->trueFalse(true)->create(['position' => 1]);
    ($this->complete)($this->l1, $this->l2);
    $attempt = $this->svc->start(($this->e)(), now());
    ($this->switchOff)();
    $message = 'No final quiz: finish all lessons to complete this course.';

    $this->actingAs($this->student)->get(route('student.quiz.attempt', $attempt))
        ->assertRedirect(route('student.courses.show', $this->course))->assertSessionHas('status', $message);
    $this->actingAs($this->student)->postJson(route('student.quiz.save', $attempt), ['answers' => []])->assertStatus(409);
    $this->actingAs($this->student)->post(route('student.quiz.submit', $attempt), ['answers' => []])
        ->assertRedirect(route('student.courses.show', $this->course));
    expect($attempt->fresh()->submitted_at)->toBeNull();
});

it('dates the certificate of a caught-up student by when they finished, not when the switch was turned off', function () {
    ($this->addQuiz)($this->l2);
    ($this->complete)($this->l1, $this->l2);
    $this->travelTo(Carbon::parse('2026-12-31 09:00'));
    ($this->takeLesson)($this->l2, 1);

    $this->travelTo(Carbon::parse('2027-01-20 09:00'));
    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0]);

    expect(($this->e)()->passed_at->toDateString())->toBe('2027-01-20')
        ->and(Certificate::sole()->data_snapshot['completion_date'])->toBe('31 December 2026');
});

it('names the lesson quiz that holds up completion on the student card', function () {
    ($this->switchOff)();
    Question::factory()->inLesson($this->l2)->trueFalse(true)->create(['position' => 1]);
    ($this->complete)($this->l1, $this->l2);
    expect(($this->e)()->completed_lessons_at)->toBeNull();

    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Pass the quiz in')->assertSee('Tissues');
});

it('counts students who passed without a final quiz as passed in the learners report', function () {
    ($this->switchOff)();
    ($this->complete)($this->l1, $this->l2);
    $other = Enrollment::factory()->for(User::factory()->create(['name' => 'Still Learning']))->for($this->course)->create();

    $this->actingAs($this->admin)->get(route('admin.courses.learners', [$this->course, 'quiz' => 'passed']))->assertOk()
        ->assertSee($this->student->name)->assertDontSee('Still Learning')->assertSee('Passed without final quiz');
    $this->actingAs($this->admin)->get(route('admin.courses.learners', [$this->course, 'quiz' => 'not_attempted']))->assertOk()
        ->assertDontSee($this->student->name)->assertSee('Still Learning')->assertSee('No final quiz');
});

it('issues at most five certificates per switch change, and none without a template', function () {
    $held = collect(range(1, 6))->map(fn () => Enrollment::factory()->for(User::factory()->create())->for($this->course)
        ->create(['completed_lessons_at' => now()]));

    $template = $this->dept->default_template_id;
    $this->dept->update(['default_template_id' => null]);
    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0])
        ->assertRedirect(route('admin.courses.quiz.edit', $this->course));
    expect(Certificate::count())->toBe(0)
        ->and($held->every(fn (Enrollment $e) => $e->fresh()->passed_at !== null))->toBeTrue();

    $this->dept->update(['default_template_id' => $template]);
    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 1])->assertRedirect();
    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0])->assertRedirect();
    expect(Certificate::count())->toBe(5)
        ->and(Certificate::where('user_id', $held->last()->user_id)->exists())->toBeFalse();
});

it('leaves other courses alone when the switch is turned off', function () {
    $elsewhere = Course::factory()->for($this->dept)->published()->create();
    // Awaiting a certificate: lessons done and the final quiz passed.
    $outside = Enrollment::factory()->for(User::factory()->create())->for($elsewhere)->create(['completed_lessons_at' => now(), 'passed_at' => now()]);
    QuizAttempt::factory()->for($outside)->create(['submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100]);
    // Would pass now if its own course's switch were turned off.
    $noQuiz = Course::factory()->for($this->dept)->published()->create(['final_quiz_required' => false]);
    $waiting = Enrollment::factory()->for(User::factory()->create())->for($noQuiz)->create(['completed_lessons_at' => now()]);
    $mine = Enrollment::factory()->for(User::factory()->create())->for($this->course)->create(['completed_lessons_at' => now()]);

    $this->actingAs($this->admin)->put(route('admin.courses.quiz.final', $this->course), ['final_quiz_required' => 0])->assertRedirect();

    expect(Certificate::where('user_id', $mine->user_id)->exists())->toBeTrue()
        ->and(Certificate::whereIn('course_id', [$elsewhere->id, $noQuiz->id])->exists())->toBeFalse()
        ->and($waiting->fresh()->passed_at)->toBeNull();
    // They were eligible all along: their own heal paths issue them.
    expect(app(CertificateIssuer::class)->issueIfEligible($outside->fresh()))->not->toBeNull();
});
