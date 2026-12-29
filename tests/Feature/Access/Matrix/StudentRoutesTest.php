<?php

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuizAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\Matrix\MatrixWorld;

/*
 * Permission matrix for the student area, the routes shared by staff and students, and the public routes.
 * Same conventions as StaffRoutesTest: allow = 2xx / 422 / redirect not to /login, deny = 403 or 404 with no data change.
 * studentA2 is a classmate of studentA (same course, own attempt and certificate); studentB is not enrolled in courseA.
 * One world per file: every section runs inside a savepoint that is rolled back.
 */

const STUDENT_STAFF = ['superAdmin', 'deptAdminA', 'deptAdminB', 'facultyA', 'facultyAUnassigned', 'facultyB'];

function studentExpect(array $allow, array $deny): array
{
    return array_merge(array_fill_keys($allow, 'allow'), array_fill_keys($deny, 'deny'));
}

/** An open quiz attempt of studentA in an extra published course of department A that studentA2 is also enrolled in. */
function sharedOpenAttempt(MatrixWorld $w): QuizAttempt
{
    $course = Course::factory()->for($w->deptA)->published()->create();
    Enrollment::factory()->for($w->studentA2)->for($course)->create();
    $enrollment = Enrollment::factory()->for($w->studentA)->for($course)->create(['completed_lessons_at' => now()]);

    return QuizAttempt::factory()->for($enrollment)->create(['started_at' => now(), 'expires_at' => now()->addHour()]);
}

/** @return list<string> */
function sectionAttempts(MatrixWorld $w): array
{
    $open = sharedOpenAttempt($w);
    $failures = [];
    foreach (['student.quiz.attempt' => ['GET', []], 'student.quiz.save' => ['POST', ['answers' => []]], 'student.quiz.submit' => ['POST', ['answers' => []]], 'student.quiz.result' => ['GET', []]] as $route => [$method, $payload]) {
        // The classmate, a stranger and every staff role are refused on studentA's attempt (open and submitted).
        $deny = ['studentA2', 'studentB', ...STUDENT_STAFF];
        $failures = array_merge($failures, $w->run($method, "{$route} (open attempt)", fn () => route($route, $open), studentExpect(['studentA'], $deny), $payload));
        $failures = array_merge($failures, $w->run($method, "{$route} (submitted attempt)", fn () => route($route, $w->attemptA), studentExpect([], $deny), $payload));
    }

    return $failures;
}

/** @return list<string> */
function sectionCertificates(MatrixWorld $w): array
{
    $deny = ['studentA2', 'studentB', ...STUDENT_STAFF];
    $failures = $w->run('GET', 'student.certificates.download', fn () => route('student.certificates.download', $w->certificateA), studentExpect(['studentA'], $deny), []);
    // Staff download: other departments and the classmate are refused.
    $failures = array_merge($failures, $w->run('GET', 'certificates.download', fn () => route('certificates.download', $w->certificateA),
        studentExpect(['superAdmin', 'deptAdminA', 'facultyA'], ['deptAdminB', 'facultyB', 'facultyAUnassigned', 'studentA', 'studentA2', 'studentB']), []));
    // A revoked certificate is no longer downloadable by its owner.
    $w->certificateA->update(['revoked_at' => now(), 'revoke_reason' => 'Revoked for the matrix']);

    return array_merge($failures, $w->run('GET', 'student.certificates.download (revoked)', fn () => route('student.certificates.download', $w->certificateA), studentExpect([], ['studentA']), []));
}

/** @return list<string> */
function sectionLessons(MatrixWorld $w): array
{
    $failures = [];
    // After lessonA: with strict lesson order an earlier unfinished lesson would lock lessonA (factory positions are random).
    $text = Lesson::factory()->textOnly()->for($w->courseA)->create(['position' => $w->lessonA->position + 1]);
    // A lesson quiz on the text lesson: studentA may start it once the lesson is read (allowed either way: a redirect).
    Question::factory()->inLesson($text)->trueFalse()->create(['position' => 1]);
    $rows = ['student.lessons.show' => ['GET', [], $w->lessonA], 'student.lessons.progress' => ['POST', ['intervals' => [[0, 5]]], $w->lessonA], 'student.lessons.read' => ['POST', [], $text],
        'student.lessons.quiz.start' => ['POST', [], $text]];
    $progress = LessonProgress::factory()->create(['lesson_id' => $w->lessonA->id, 'enrollment_id' => $w->enrollmentA->id, 'watched_intervals' => [], 'last_heartbeat_at' => now()]);

    foreach ($rows as $route => [$method, $payload, $lesson]) {
        // studentB has no enrolment in courseA: refused, and no progress row appears (the snapshot watches lesson_progress).
        $failures = array_merge($failures, $w->run($method, "{$route} (not enrolled)", fn () => route($route, $lesson), studentExpect(['studentA'], ['studentB', ...STUDENT_STAFF]), $payload));
    }

    // The classmate is enrolled, so these work for them, but only on their own enrolment: studentA's progress row never moves.
    $before = $progress->fresh()->getAttributes();
    $rowsBefore = LessonProgress::where('enrollment_id', $w->enrollmentA->id)->count();
    foreach ($rows as $route => [$method, $payload, $lesson]) {
        DB::beginTransaction();
        $w->as('studentA2');
        MatrixWorld::send($method, route($route, $lesson), $payload);
        $progress->fresh()->getAttributes() == $before || $failures[] = "studentA2 {$method} {$route} changed studentA's progress row";
        LessonProgress::where('enrollment_id', $w->enrollmentA->id)->count() === $rowsBefore || $failures[] = "studentA2 {$method} {$route} added a row to studentA's enrolment";
        DB::rollBack();
        auth()->logout();
    }

    return $failures;
}

/** @return list<string> */
function sectionCourseStates(MatrixWorld $w): array
{
    $failures = [];
    // Draft course: enrolled or not, a student gets nothing.
    $draft = Course::factory()->for($w->deptA)->create(['status' => CourseStatus::Draft]);
    $lesson = Lesson::factory()->for($draft)->create();
    Enrollment::factory()->for($w->studentA)->for($draft)->create();
    $deny = studentExpect([], ['studentA', 'studentB']);
    foreach ([['student.courses.show', 'GET', $draft], ['student.courses.enroll', 'POST', $draft], ['student.quiz.start', 'POST', $draft],
        ['student.lessons.show', 'GET', $lesson], ['student.lessons.progress', 'POST', $lesson], ['student.lessons.read', 'POST', $lesson],
        ['student.lessons.quiz.start', 'POST', $lesson]] as [$route, $method, $target]) {
        $failures = array_merge($failures, $w->run($method, "{$route} (draft course)", fn () => route($route, $target), $deny, ['intervals' => [[0, 5]]]));
    }

    // quiz.start without an enrolment is refused; plain allow rows for the pages every student may open.
    $failures = array_merge($failures, $w->run('POST', 'student.quiz.start (not enrolled)', fn () => route('student.quiz.start', $w->courseA), studentExpect([], ['studentB']), []));
    $everyStudent = studentExpect(['studentA', 'studentA2', 'studentB'], STUDENT_STAFF);
    foreach (['student.dashboard', 'student.catalogue', 'student.courses.index', 'student.certificates.index'] as $route) {
        $failures = array_merge($failures, $w->run('GET', $route, fn () => route($route), $everyStudent, []));
    }
    $failures = array_merge($failures, $w->run('GET', 'student.courses.show', fn () => route('student.courses.show', $w->courseA), $everyStudent, []));
    $failures = array_merge($failures, $w->run('POST', 'student.courses.enroll', fn () => route('student.courses.enroll', $w->courseB), studentExpect(['studentA', 'studentB'], STUDENT_STAFF), []));

    // Archived: enrolled students may finish the course (design section 5); a student without an enrolment gets nothing.
    $w->courseA->update(['status' => CourseStatus::Archived]);
    $failures = array_merge($failures, $w->run('GET', 'student.lessons.show (archived course)', fn () => route('student.lessons.show', $w->lessonA), studentExpect(['studentA', 'studentA2'], ['studentB']), []));
    $failures = array_merge($failures, $w->run('POST', 'student.courses.enroll (archived course)', fn () => route('student.courses.enroll', $w->courseA), studentExpect([], ['studentB']), []));

    return $failures;
}

/** @return list<string> */
function sectionCertificateList(MatrixWorld $w): array
{
    $failures = [];
    foreach ([['studentA2', $w->certificateA2, $w->certificateA], ['studentA', $w->certificateA, $w->certificateA2]] as [$actor, $own, $other]) {
        $w->as($actor);
        $page = MatrixWorld::send('GET', route('student.certificates.index'));
        $html = $page->getContent();
        $page->getStatusCode() === 200 || $failures[] = "{$actor} certificates.index -> {$page->getStatusCode()}";
        str_contains($html, $own->number) || $failures[] = "{$actor} does not see their own certificate number";
        str_contains($html, $other->number) && $failures[] = "{$actor} sees another student's certificate number {$other->number}";
        auth()->logout();
    }

    return $failures;
}

/** The public course page: anyone for a published course of an active department, nobody otherwise. */
function sectionPreview(MatrixWorld $w): array
{
    $actors = ['guest', 'studentA', 'studentB', ...STUDENT_STAFF];
    $url = fn () => route('courses.preview', $w->courseA);
    $failures = $w->run('GET', 'courses.preview', $url, studentExpect($actors, []), []);

    foreach ([CourseStatus::Draft, CourseStatus::Archived] as $status) {
        $w->courseA->update(['status' => $status]);
        $failures = array_merge($failures, $w->run('GET', "courses.preview ({$status->value} course)", $url, studentExpect([], $actors), []));
    }
    $w->courseA->update(['status' => CourseStatus::Published]);
    $w->deptA->update(['active' => false]);

    return array_merge($failures, $w->run('GET', 'courses.preview (inactive department)', $url, studentExpect([], $actors), []));
}

/** @return list<string> */
function sectionNotes(MatrixWorld $w): array
{
    return $w->run('GET', 'lessons.notes', fn () => route('lessons.notes', $w->lessonA),
        studentExpect(['studentA', 'studentA2', 'facultyA', 'deptAdminA', 'superAdmin'], ['studentB', 'facultyB', 'deptAdminB', 'facultyAUnassigned']), []);
}

/** @return list<string> */
function sectionSweep(MatrixWorld $w): array
{
    $failures = [];
    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        if (! str_starts_with($name, 'student.') && $name !== 'lessons.notes') {
            continue;
        }
        $args = [];
        foreach ($route->parameterNames() as $param) {
            $args[$param] = match ($param) {
                'course' => $w->courseA, 'lesson' => $w->lessonA, 'attempt' => $w->attemptA, 'certificate' => $w->certificateA,
            };
        }
        $method = $route->methods()[0];
        if (str_starts_with($name, 'student.')) {
            foreach (['superAdmin', 'deptAdminA', 'facultyA'] as $actor) {
                $w->as($actor);
                $status = MatrixWorld::send($method, route($name, $args))->getStatusCode();
                $status === 403 || $failures[] = "{$actor} {$method} {$name}: expected 403, got {$status}";
                auth()->logout();
            }
        }
        $guest = MatrixWorld::send($method, route($name, $args));
        ($guest->getStatusCode() === 302 && parse_url((string) $guest->headers->get('Location'), PHP_URL_PATH) === '/login')
            || $failures[] = "guest {$method} {$name}: expected redirect to /login, got {$guest->getStatusCode()}";
    }

    return $failures;
}

it('applies the permission matrix to the student and shared routes (one world, a savepoint per section)', function () {
    config(['app.debug' => false]);
    $w = MatrixWorld::build();
    $before = $w->snapshot();

    $failures = [];
    foreach (['sectionAttempts', 'sectionCertificates', 'sectionLessons', 'sectionCourseStates', 'sectionCertificateList', 'sectionNotes', 'sectionPreview', 'sectionSweep'] as $section) {
        DB::beginTransaction();
        $failures = array_merge($failures, array_map(fn ($f) => "[{$section}] {$f}", $section($w)));
        DB::rollBack();
        auth()->logout();
    }

    expect($failures)->toBe([])->and($w->snapshot())->toEqual($before);
});

it('shows a verified certificate without the student\'s email or phone', function () {
    $w = MatrixWorld::build();
    $w->studentA->update(['email' => 'private.person@example.test']);
    $cert = $w->certificateA;
    $snapshot = $cert->data_snapshot;
    $snapshot['student_email'] = 'private.person@example.test';
    $snapshot['student_phone'] = '9876543210';
    $cert->update(['data_snapshot' => $snapshot]);

    $byCode = $this->get(route('verify.show', $cert->verify_code))->assertOk();
    $byNumber = $this->get(route('verify.index', ['number' => $cert->number]))->assertOk();
    foreach ([$byCode, $byNumber] as $response) {
        $response->assertSee($cert->number)
            ->assertDontSee('private.person@example.test')
            ->assertDontSee('9876543210');
    }
});

it('serves /media and /branding without a session cookie, and only the names the app writes', function () {
    Storage::fake('public');
    Storage::fake('local');
    $uuid = '3f2b8c1e-5a4d-4e6f-8a9b-0c1d2e3f4a5b';
    Storage::disk('public')->put("courses/covers/{$uuid}.webp", 'webp-bytes');
    Storage::disk('local')->put("branding/{$uuid}.png", 'png-bytes');
    Storage::disk('local')->put('lesson-notes/x.pdf', 'private');

    foreach ([route('media.show', "courses/covers/{$uuid}.webp"), route('branding.show', "{$uuid}.png"), route('theme.css')] as $url) {
        $this->get($url)->assertOk()->assertCookieMissing(config('session.cookie'));
    }
    foreach (['/media/lesson-notes/x.pdf', '/media/../private/lesson-notes/x.pdf', '/media/courses/covers/../../../private/lesson-notes/x.pdf', '/branding/..%2Flesson-notes%2Fx.pdf'] as $url) {
        expect($this->get($url)->getStatusCode())->toBe(404, $url);
    }
});

it('does not let a pending student log in (also covered in the Auth tests)', function () {
    $w = MatrixWorld::build();
    $this->post('/login', ['email' => $w->pendingStudent->email, 'password' => 'password'])->assertSessionHasErrors();
    $this->assertGuest();
});

it('refuses unsigned and tampered requests to the framework storage routes, as a guest and as a student', function () {
    // storage.local (GET|HEAD storage/{path}) and storage.local.upload (PUT) exist because the local disk has serve => true.
    // Laravel only serves them for a valid signature; nothing in the app signs them, so no request here may reach a private file.
    $w = MatrixWorld::build();
    $path = $w->certificateA->pdf_path;
    $other = 'lesson-notes/A.pdf';

    foreach (['guest', 'studentA', 'studentA2', 'studentB'] as $actor) {
        $actor === 'guest' ? auth()->logout() : $w->as($actor);
        foreach ([
            ['GET', "/storage/{$path}"],
            ['GET', "/storage/{$path}?signature=deadbeef"],
            ['GET', "/storage/{$other}?expires=".(time() + 3600).'&signature=0000'],
            ['GET', "/storage/{$path}?expires=1&signature=0000"],
            ['PUT', "/storage/{$path}"],
            ['PUT', '/storage/certificates/new.pdf?signature=deadbeef'],
        ] as [$method, $url]) {
            $response = MatrixWorld::send($method, $url, []);
            expect($response->getStatusCode())->toBeIn([401, 403, 404], "{$actor} {$method} {$url}");
            expect($response->getContent())->not->toContain('%PDF');
        }
        expect(Storage::disk('local')->exists('certificates/new.pdf'))->toBeFalse();
        auth()->logout();
    }
});
