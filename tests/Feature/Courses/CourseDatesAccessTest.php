<?php

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Quiz\QuizAttempts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * The course runs 01 Mar 2026 to 31 Mar 2026 in IST: from 2026-02-28 18:30:00 UTC
 * to 2026-03-31 18:29:59 UTC.
 */
const DATES_BEFORE = 'Lessons open on 01 Mar 2026.';
const DATES_AFTER = 'This course ended on 31 Mar 2026.';

beforeEach(function () {
    Storage::fake('local');
    config(['certificates.compress' => false]);
    $this->travelTo(Carbon::parse('2026-03-10 10:00', 'UTC'));
    $this->dept = Department::factory()->create(['code' => 'DATE']);
    $template = CertificateTemplate::factory()->for($this->dept)->withVersion()->create();
    $this->dept->update(['default_template_id' => $template->id]);
    $this->course = Course::factory()->for($this->dept)->published()->dated('2026-03-01', '2026-03-31')->create(['pass_percent' => 50]);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
});

/** A video lesson with a quiz, a text lesson, and a course quiz question. */
function datesCourseContent(): array
{
    $video = Lesson::factory()->for(test()->course)->video()->create(['position' => 1]);
    $text = Lesson::factory()->for(test()->course)->textOnly()->create(['position' => 2]);
    Question::factory()->inLesson($video)->trueFalse(true)->create();
    Question::factory()->for(test()->course)->trueFalse(true)->create();

    return [$video, $text];
}

/** Lesson 1 completed and its quiz passed, so lesson 2 is open by the lesson order. */
function datesFirstLessonDone(Lesson $video): void
{
    LessonProgress::updateOrCreate(
        ['enrollment_id' => test()->enrollment->id, 'lesson_id' => $video->id],
        ['completed_at' => now(), 'watched_intervals' => [], 'last_heartbeat_at' => now()],
    );
    QuizAttempt::factory()->for(test()->enrollment)->create([
        'lesson_id' => $video->id, 'submitted_at' => now(), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100,
    ]);
}

/** The href of a lesson link, exactly (lessons/1 must not match lessons/12). */
function datesLessonHref(Lesson $lesson): string
{
    return 'href="'.route('student.lessons.show', $lesson).'"';
}

/** A course quiz question and an enrolment with every lesson done, ready to take the course quiz. */
function datesQuizReady(): Question
{
    test()->enrollment->update(['completed_lessons_at' => now()]);

    return Question::factory()->for(test()->course)->trueFalse(true)->create(['position' => 1]);
}

/** Start the course quiz and submit the right answer, at the current time. */
function datesPass(Question $q): QuizAttempt
{
    $svc = app(QuizAttempts::class);
    $attempt = $svc->start(test()->enrollment->fresh(), now());
    $true = collect($attempt->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id'];

    return $svc->submit($attempt, [$q->id => [$true]], now());
}

it('refuses lessons, progress, mark read and both quizzes outside the course dates', function (string $now, string $message) {
    [$video, $text] = datesCourseContent();
    // Every action below would be allowed inside the dates, so the refusal can only come from them.
    // Lesson 1 is done but its quiz not passed: lesson 1 and its quiz are open.
    LessonProgress::factory()->create(['enrollment_id' => $this->enrollment->id, 'lesson_id' => $video->id, 'completed_at' => now()]);
    $this->travelTo(Carbon::parse($now, 'UTC'));
    $course = route('student.courses.show', $this->course);
    $this->actingAs($this->student);

    $this->get(route('student.lessons.show', $video))->assertRedirect($course)
        ->assertSessionHas('status', $message)->assertSessionHas('status_tone', 'warning');
    $this->postJson(route('student.lessons.progress', $video), ['intervals' => [[0, 5]]])
        ->assertStatus(423)->assertExactJson(['message' => $message]);
    $this->post(route('student.lessons.quiz.start', $video))->assertRedirect($course)->assertSessionHas('status', $message);

    // Lesson 1's quiz passed: lesson 2 is open by the lesson order, and the course quiz once every lesson is done.
    datesFirstLessonDone($video);
    $this->enrollment->update(['completed_lessons_at' => now()]);
    $this->post(route('student.lessons.read', $text))->assertRedirect($course)->assertSessionHas('status', $message);
    $this->post(route('student.quiz.start', $this->course))->assertRedirect($course)->assertSessionHas('status', $message);

    expect(LessonProgress::where('lesson_id', $text->id)->exists())->toBeFalse()
        ->and(QuizAttempt::whereNull('lesson_id')->count())->toBe(0)
        ->and(QuizAttempt::count())->toBe(1);
})->with([
    'before the start' => ['2026-02-28 18:29:59', DATES_BEFORE],
    'after the end' => ['2026-03-31 18:30:00', DATES_AFTER],
]);

it('shows the dates notice on the course page and hides the lesson links', function (string $now, string $message) {
    // Lesson 1, which the lesson order never locks: its link is hidden by the dates alone.
    [$video] = datesCourseContent();
    $this->travelTo(Carbon::parse($now, 'UTC'));

    $html = $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee($message)
        ->assertDontSee(datesLessonHref($video), false)
        ->assertDontSee(route('student.quiz.start', $this->course))
        ->getContent();
    expect(substr_count($html, $message))->toBe(1);
})->with([
    'before the start' => ['2026-02-20 10:00', DATES_BEFORE],
    'after the end' => ['2026-04-02 10:00', DATES_AFTER],
]);

it('says it only once when a refusal has just flashed the same text', function () {
    [$video] = datesCourseContent();
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));

    $html = $this->actingAs($this->student)->followingRedirects()->get(route('student.lessons.show', $video))->assertOk()->getContent();

    expect(substr_count($html, DATES_AFTER))->toBe(1);
});

it('opens the lessons on the start date', function () {
    [$video] = datesCourseContent();
    $this->travelTo(Carbon::parse('2026-02-28 18:30:00', 'UTC'));

    $this->actingAs($this->student)->get(route('student.lessons.show', $video))->assertOk();
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertDontSee(DATES_BEFORE)
        ->assertSee(datesLessonHref($video), false);
});

it('does not accept an attempt left open at the end', function () {
    $q = datesQuizReady();
    $this->travelTo(Carbon::parse('2026-03-31 12:00', 'UTC'));
    $attempt = app(QuizAttempts::class)->start($this->enrollment->fresh(), now());
    $true = collect($attempt->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id'];

    $this->travelTo(Carbon::parse('2026-03-31 18:30:00', 'UTC'));
    $this->actingAs($this->student);
    $this->postJson(route('student.quiz.save', $attempt), ['answers' => [$q->id => [$true]]])
        ->assertStatus(423)->assertExactJson(['message' => DATES_AFTER]);
    $this->post(route('student.quiz.submit', $attempt), ['answers' => [$q->id => [$true]]])
        ->assertRedirect(route('student.courses.show', $this->course))->assertSessionHas('status', DATES_AFTER);
    $this->get(route('student.quiz.attempt', $attempt))
        ->assertRedirect(route('student.courses.show', $this->course))->assertSessionHas('status', DATES_AFTER);

    // The service refuses too, whoever calls it.
    $svc = app(QuizAttempts::class);
    $svc->saveDraft($attempt, [$q->id => [$true]], now());
    expect($svc->submit($attempt, [$q->id => [$true]], now())->isOpen())->toBeTrue();

    $attempt->refresh();
    expect($attempt->submitted_at)->toBeNull()
        ->and($attempt->answers()->first()->selected_option_ids)->toBeEmpty()
        ->and($this->enrollment->fresh()->passed_at)->toBeNull()
        ->and(Certificate::count())->toBe(0);
});

it('still grades a timed attempt whose time ran out before the end', function () {
    $q = datesQuizReady();
    $this->course->update(['time_limit_minutes' => 10]);
    $this->travelTo(Carbon::parse('2026-03-31 18:00', 'UTC'));
    $attempt = app(QuizAttempts::class)->start($this->enrollment->fresh(), now());
    $true = collect($attempt->questions_snapshot[0]['options'])->firstWhere('text', 'True')['id'];
    app(QuizAttempts::class)->saveDraft($attempt, [$q->id => [$true]], now());

    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();

    $attempt->refresh();
    expect($attempt->submitted_at->toDateTimeString())->toBe('2026-03-31 18:10:00')
        ->and($attempt->passed)->toBeTrue()
        ->and(Certificate::count())->toBe(1);
});

it('issues the certificate for a pass on the last day, which still downloads after the end', function () {
    $q = datesQuizReady();
    $this->travelTo(Carbon::parse('2026-03-31 18:29:00', 'UTC'));
    datesPass($q);
    $certificate = Certificate::sole();

    $this->travelTo(Carbon::parse('2026-05-01 10:00', 'UTC'));
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee([DATES_AFTER, 'Passed!'])
        ->assertSee(route('student.certificates.download', $certificate));
    $this->actingAs($this->student)->get(route('student.certificates.download', $certificate))->assertOk();
});

it('issues a certificate held up at pass time when the course page is opened after the end', function () {
    $q = datesQuizReady();
    $this->dept->update(['default_template_id' => null]);
    $this->travelTo(Carbon::parse('2026-03-20 10:00', 'UTC'));
    datesPass($q);
    expect(Certificate::count())->toBe(0);

    $this->dept->update(['default_template_id' => CertificateTemplate::factory()->for($this->dept)->withVersion()->create()->id]);
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();

    expect(Certificate::count())->toBe(1);
});

it('issues a certificate only for a pass by the end of the end date', function (string $passedAt, bool $issued) {
    datesQuizReady();
    $this->enrollment->update(['passed_at' => Carbon::parse($passedAt, 'UTC')]);
    QuizAttempt::factory()->for($this->enrollment)->create([
        'submitted_at' => Carbon::parse($passedAt, 'UTC'), 'passed' => true, 'marks_obtained' => 1, 'marks_total' => 1, 'percent' => 100,
    ]);
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));

    expect(Enrollment::whereKey($this->enrollment->id)->awaitingCertificate()->exists())->toBe($issued)
        ->and(app(CertificateIssuer::class)->issueIfEligible($this->enrollment->fresh()) !== null)->toBe($issued)
        ->and(Certificate::count())->toBe($issued ? 1 : 0);
})->with([
    'the last second' => ['2026-03-31 18:29:59', true],
    'one second late' => ['2026-03-31 18:30:00', false],
]);

it('reopens the lessons when the end date is extended, keeping the progress', function () {
    [$video] = datesCourseContent();
    $progress = LessonProgress::factory()->create([
        'enrollment_id' => $this->enrollment->id, 'lesson_id' => $video->id,
        'watched_intervals' => [[0, 120]], 'percent_watched' => 40, 'last_heartbeat_at' => now(),
    ]);
    $before = $progress->fresh()->getAttributes();
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));
    $this->actingAs($this->student)->get(route('student.lessons.show', $video))->assertRedirect(route('student.courses.show', $this->course));
    expect($progress->fresh()->getAttributes())->toBe($before);

    $this->course->update(['ends_on' => '2026-04-30']);
    $this->actingAs($this->student)->get(route('student.lessons.show', $video))->assertOk();

    $after = $progress->fresh();
    expect($after->watched_intervals)->toBe([[0, 120]])
        ->and((int) $after->percent_watched)->toBe(40)
        ->and($after->completed_at)->toBeNull();
});

it('leaves a course without dates unchanged', function () {
    $this->course->update(['starts_on' => null, 'ends_on' => null]);
    [$video, $text] = datesCourseContent();
    $this->travelTo(Carbon::parse('2030-01-01 10:00', 'UTC'));
    $this->actingAs($this->student);

    $this->get(route('student.lessons.show', $video))->assertOk();
    $this->postJson(route('student.lessons.progress', $video), ['intervals' => [[0, 5]]])->assertOk();
    datesFirstLessonDone($video);
    $this->post(route('student.lessons.read', $text))->assertRedirect(route('student.lessons.show', $text));
    $this->get(route('student.courses.show', $this->course))->assertOk()
        ->assertDontSee('Lessons open on')->assertDontSee('This course ended on');
});

it('shows an enrolled student Starts and Ended badges on My courses and the dashboard', function (string $now, string $badge, string $absent) {
    $this->travelTo(Carbon::parse($now, 'UTC'));

    foreach (['student.courses.index', 'student.dashboard'] as $page) {
        $this->actingAs($this->student)->get(route($page))->assertOk()
            ->assertSee($badge, false)->assertDontSee($absent, false);
    }
})->with([
    'before the start' => ['2026-02-20 10:00', 'Starts 01 Mar 2026', '>Ended<'],
    'after the end' => ['2026-04-02 10:00', '>Ended<', '>Closed<'],
]);

it('sends an enrolled student who enrols again after the end to the course page without an error', function () {
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));

    $this->actingAs($this->student)->post(route('student.courses.enroll', $this->course))
        ->assertRedirect(route('student.courses.show', $this->course))
        ->assertSessionMissing('status');
    expect(Enrollment::count())->toBe(1);
});

it('does not promise lessons on the public preview of an ended course', function () {
    Lesson::factory()->for($this->course)->video()->create(['position' => 1]);
    Lesson::factory()->for($this->course)->textOnly()->create(['position' => 2]);
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));

    $this->get(route('courses.preview', $this->course))->assertOk()
        ->assertSee('This course has ended')
        ->assertDontSee(['Log in to watch', 'Log in to read', 'Log in to start watching']);
});

it('shows the completion card as ended and drops the unlock hints after the end', function () {
    [$video] = datesCourseContent();
    $this->course->forceFill(['final_quiz_required' => false])->save();
    // Lesson 1 is not done, so lesson 2 is locked by the lesson order.
    $page = fn () => $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();
    $page()->assertSee(['to unlock', 'In progress']);

    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));
    $page()->assertSee(['Completing the course', 'Course ended', '0/2 lessons done'])
        ->assertDontSee(['to unlock', 'In progress', 'finish all lessons']);
});

it('keeps the passed state on the completion card after the end', function () {
    $this->course->forceFill(['final_quiz_required' => false])->save();
    $this->enrollment->update(['completed_lessons_at' => now(), 'passed_at' => now()]);
    $this->travelTo(Carbon::parse('2026-04-02 10:00', 'UTC'));

    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()
        ->assertSee('Course complete')->assertDontSee('Course ended');
});

it('marks ended and not yet started courses on the public home page', function (string $now, string $badge) {
    $this->travelTo(Carbon::parse($now, 'UTC'));

    $this->get('/')->assertOk()->assertSee($this->course->title)->assertSee($badge, false);
})->with([
    'before the start' => ['2026-02-20 10:00', 'Starts 01 Mar 2026'],
    'after the end' => ['2026-04-02 10:00', '>Closed<'],
]);
