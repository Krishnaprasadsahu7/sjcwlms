<?php

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\Matrix\MatrixWorld;

/*
 * Permission matrix for the student area, the routes shared by staff and students, and the public routes.
 * Same conventions as StaffRoutesTest: allow = 2xx / 422 / redirect not to /login, deny = 403 or 404 with no data change.
 */

const STAFF_ACTORS = ['superAdmin', 'deptAdminA', 'deptAdminB', 'facultyA', 'facultyAUnassigned', 'facultyB'];

/** @param list<string> $allow */
function studentExpectations(array $allow, array $deny): array
{
    return array_merge(array_fill_keys($allow, 'allow'), array_fill_keys($deny, 'deny'));
}

/** An open (unsubmitted) quiz attempt of studentA in an extra published course of department A. */
function openAttemptOfStudentA(MatrixWorld $w): QuizAttempt
{
    $course = Course::factory()->for($w->deptA)->published()->create();
    $enrollment = Enrollment::factory()->for($w->studentA)->for($course)->create(['completed_lessons_at' => now()]);

    return QuizAttempt::factory()->for($enrollment)->create(['started_at' => now(), 'expires_at' => now()->addHour()]);
}

it('keeps one student out of another student\'s quiz attempt', function (string $route, string $method, array $payload) {
    $w = MatrixWorld::build();
    $attempt = openAttemptOfStudentA($w);
    $expect = studentExpectations(['studentA'], ['studentB', ...STAFF_ACTORS]);

    expect($w->run($method, $route, fn () => route($route, $attempt), $expect, $payload))->toBe([]);

    // And on the submitted attempt (result is the only page a student sees there; studentB is denied everywhere).
    $expectSubmitted = studentExpectations([], ['studentB', ...STAFF_ACTORS]);
    expect($w->run($method, $route, fn () => route($route, $w->attemptA), $expectSubmitted, $payload))->toBe([]);
})->with([
    'show' => ['student.quiz.attempt', 'GET', []],
    'save' => ['student.quiz.save', 'POST', ['answers' => []]],
    'submit' => ['student.quiz.submit', 'POST', ['answers' => []]],
    'result' => ['student.quiz.result', 'GET', []],
]);

it('lets a student download only their own active certificate', function () {
    $w = MatrixWorld::build();
    $expect = studentExpectations(['studentA'], ['studentB', ...STAFF_ACTORS]);

    expect($w->run('GET', 'student.certificates.download', fn () => route('student.certificates.download', $w->certificateA), $expect, []))->toBe([]);
});

it('lets staff download a certificate only for their own department (certificates.download)', function () {
    $w = MatrixWorld::build();
    // Task 1 covers every actor; these are the cross-department rows named in the plan.
    $expect = studentExpectations(['superAdmin', 'deptAdminA', 'facultyA'], ['deptAdminB', 'facultyB', 'facultyAUnassigned', 'studentA', 'studentB']);

    expect($w->run('GET', 'certificates.download', fn () => route('certificates.download', $w->certificateA), $expect, []))->toBe([]);
});

it('requires enrolment for lesson show, progress and read, and never creates a progress row for a stranger', function (string $route, string $method, array $payload) {
    $w = MatrixWorld::build();
    $lesson = Lesson::factory()->textOnly()->for($w->courseA)->create();
    // studentA has opened the video lesson before, so the heartbeat has a row to update.
    LessonProgress::factory()->create(['lesson_id' => $w->lessonA->id, 'enrollment_id' => $w->enrollmentA->id, 'watched_intervals' => [], 'last_heartbeat_at' => now()]);
    $target = $route === 'student.lessons.read' ? $lesson : $w->lessonA;
    $expect = studentExpectations(['studentA'], ['studentB', ...STAFF_ACTORS]);

    $progressRows = LessonProgress::count();
    $strangers = studentExpectations([], ['studentB']);
    expect($w->run($method, $route, fn () => route($route, $target), $strangers, $payload))->toBe([])
        ->and(LessonProgress::count())->toBe($progressRows);
    expect($w->run($method, $route, fn () => route($route, $target), $expect, $payload))->toBe([]);
})->with([
    'show' => ['student.lessons.show', 'GET', []],
    'progress' => ['student.lessons.progress', 'POST', ['intervals' => [[0, 5]]]],
    'read' => ['student.lessons.read', 'POST', []],
]);

it('denies lessons of a draft course even to an enrolled student', function (string $route, string $method, array $payload) {
    $w = MatrixWorld::build();
    $draft = Course::factory()->for($w->deptA)->create(['status' => CourseStatus::Draft]);
    $lesson = Lesson::factory()->for($draft)->create();
    Enrollment::factory()->for($w->studentA)->for($draft)->create();

    expect($w->run($method, $route, fn () => route($route, $lesson), studentExpectations([], ['studentA', 'studentB']), $payload))->toBe([])
        ->and(LessonProgress::where('lesson_id', $lesson->id)->count())->toBe(0);
})->with([
    'show' => ['student.lessons.show', 'GET', []],
    'progress' => ['student.lessons.progress', 'POST', ['intervals' => [[0, 5]]]],
    'read' => ['student.lessons.read', 'POST', []],
]);

it('archived courses: enrolled students may finish them, others are denied', function () {
    // Design §5: "Students already enrolled can finish them." A student without an enrolment gets nothing.
    $w = MatrixWorld::build();
    $w->courseA->update(['status' => CourseStatus::Archived]);
    $expect = studentExpectations(['studentA'], ['studentB']);

    expect($w->run('GET', 'archived lesson', fn () => route('student.lessons.show', $w->lessonA), $expect, []))->toBe([]);
});

it('serves lesson notes to enrolled students and assigned staff only', function () {
    $w = MatrixWorld::build();
    $expect = studentExpectations(
        ['studentA', 'facultyA', 'deptAdminA', 'superAdmin'],
        ['studentB', 'facultyB', 'deptAdminB', 'facultyAUnassigned'],
    );

    expect($w->run('GET', 'lessons.notes', fn () => route('lessons.notes', $w->lessonA), $expect, []))->toBe([]);
});

it('answers 403 to staff on every student.* route', function () {
    $w = MatrixWorld::build();
    $before = $w->snapshot();
    $failures = [];
    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        if (! str_starts_with($name, 'student.')) {
            continue;
        }
        $args = [];
        foreach ($route->parameterNames() as $param) {
            $args[$param] = match ($param) {
                'course' => $w->courseA, 'lesson' => $w->lessonA, 'attempt' => $w->attemptA, 'certificate' => $w->certificateA,
            };
        }
        foreach (['superAdmin', 'deptAdminA', 'facultyA'] as $actor) {
            $w->as($actor);
            $method = $route->methods()[0];
            $status = MatrixWorld::send($method, route($name, $args))->getStatusCode();
            $status === 403 || $failures[] = "{$actor} {$method} {$name} -> {$status}";
            auth()->logout();
        }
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

it('serves /media and /branding without a session cookie', function () {
    Storage::fake('public');
    Storage::fake('local');
    $uuid = '3f2b8c1e-5a4d-4e6f-8a9b-0c1d2e3f4a5b';
    Storage::disk('public')->put("courses/covers/{$uuid}.webp", 'webp-bytes');
    Storage::disk('local')->put("branding/{$uuid}.png", 'png-bytes');

    foreach ([route('media.show', "courses/covers/{$uuid}.webp"), route('branding.show', "{$uuid}.png"), route('theme.css')] as $url) {
        $this->get($url)->assertOk()->assertCookieMissing(config('session.cookie'));
    }
});

it('does not let a pending student log in (covered in Auth tests)', function () {
    $w = MatrixWorld::build();
    $this->post('/login', ['email' => $w->pendingStudent->email, 'password' => 'password'])->assertSessionHasErrors();
    $this->assertGuest();
});
