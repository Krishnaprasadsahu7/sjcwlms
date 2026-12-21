<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Access\Matrix\MatrixWorld;

/*
 * Permission matrix for the staff area (every admin.* route plus the staff certificate download).
 *
 * Each row is (route, owner side) x actor -> allow|deny. "A" objects belong to department A, "B" to B.
 * allow = 2xx or a redirect that is not to /login; deny = 403/404 and nothing changed in the database.
 *
 * Kinds (who may act on an object of department S, O = the other department):
 *   admin  : super admin and the dept admin of S              (CertificatePolicy, CertificateTemplatePolicy, CoursePolicy::assignFaculty, UserPolicy)
 *   course : admin + faculty of S assigned to the course      (CoursePolicy::update / viewLearners)
 *   super  : super admin only
 */

/** @return array{allow: list<string>, deny: list<string>} */
function matrixActors(string $kind, string $side): array
{
    $other = $side === 'A' ? 'B' : 'A';

    return match ($kind) {
        'admin' => [
            'allow' => ['superAdmin', "deptAdmin{$side}"],
            'deny' => ["deptAdmin{$other}", "faculty{$side}", "faculty{$other}", 'facultyAUnassigned'],
        ],
        'course' => [
            'allow' => ['superAdmin', "deptAdmin{$side}", "faculty{$side}"],
            'deny' => ["deptAdmin{$other}", "faculty{$other}", 'facultyAUnassigned'],
        ],
        'super' => [
            'allow' => ['superAdmin'],
            'deny' => ['deptAdminA', 'deptAdminB', 'facultyA', 'facultyB', 'facultyAUnassigned'],
        ],
    };
}

/**
 * [route, method, params (route parameter => World property prefix, side letter appended), kind, payload, watched model prop prefixes].
 * 'staffTarget' and 'studentTarget' are special: facultyAUnassigned/facultyB and studentA/studentB.
 */
function matrixObjectRoutes(): array
{
    $reason = ['reason' => 'Issued in error by mistake'];
    $lesson = ['title' => 'Edited lesson', 'notes_text' => 'x'];
    $course = ['title' => 'Edited course', 'description' => 'd'];

    return [
        // Courses: CoursePolicy. Faculty can edit/publish/archive assigned courses (design §3, "Create, edit, publish courses: courses assigned to them").
        ['admin.courses.edit', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.update', 'PUT', ['course' => 'course'], 'course', $course, ['course']],
        ['admin.courses.publish', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.archive', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.unarchive', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.faculty', 'PUT', ['course' => 'course'], 'admin', ['faculty' => []], ['course']],
        ['admin.courses.learners', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.learners.export', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.lessons.create', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.lessons.store', 'POST', ['course' => 'course'], 'course', $lesson, ['course']],
        ['admin.courses.lessons.reorder', 'POST', ['course' => 'course'], 'course', ['order' => []], ['course']],
        ['admin.lessons.edit', 'GET', ['lesson' => 'lesson'], 'course', [], []],
        ['admin.lessons.update', 'PUT', ['lesson' => 'lesson'], 'course', $lesson, ['lesson']],
        ['admin.lessons.destroy', 'DELETE', ['lesson' => 'lesson'], 'course', [], ['lesson']],
        ['admin.courses.questions.create', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.questions.store', 'POST', ['course' => 'course'], 'course', ['type' => 'mcq', 'text' => 'Q?'], ['course']],
        ['admin.courses.questions.reorder', 'POST', ['course' => 'course'], 'course', ['order' => []], ['course']],
        ['admin.questions.edit', 'GET', ['question' => 'question'], 'course', [], []],
        ['admin.questions.update', 'PUT', ['question' => 'question'], 'course', ['type' => 'mcq', 'text' => 'Changed?'], ['question']],
        ['admin.questions.destroy', 'DELETE', ['question' => 'question'], 'course', [], ['question']],
        ['admin.questions.accept-answer', 'POST', ['question' => 'question'], 'course', ['answer' => 'x'], ['question']],
        ['admin.courses.quiz.edit', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.quiz.update', 'PUT', ['course' => 'course'], 'course', ['pass_percent' => 60], ['course']],
        ['admin.courses.quiz.results', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.quiz-attempts.show', 'GET', ['attempt' => 'attempt'], 'course', [], []],

        // Issued certificates: viewing follows the learners pages; revoke, reissue and reset are admins only (CertificatePolicy).
        ['admin.certificates.show', 'GET', ['certificate' => 'certificate'], 'course', [], []],
        ['certificates.download', 'GET', ['certificate' => 'certificate'], 'course', [], []],
        ['admin.certificates.revoke', 'POST', ['certificate' => 'certificate'], 'admin', $reason, ['certificate']],
        ['admin.certificates.reissue', 'POST', ['certificate' => 'certificate'], 'admin', [], ['certificate']],
        ['admin.enrollments.reset', 'POST', ['enrollment' => 'enrollment'], 'admin', [], ['enrollment']],

        // Certificate design and grade bands: dept admin of the department or super admin (CertificateTemplatePolicy).
        ['admin.templates.edit', 'GET', ['template' => 'template'], 'admin', [], []],
        ['admin.templates.versions.store', 'POST', ['template' => 'template'], 'admin', ['elements' => []], ['template']],
        ['admin.templates.preview', 'POST', ['template' => 'template'], 'admin', ['elements' => []], []],
        ['admin.templates.restore', 'POST', ['template' => 'template'], 'admin', ['version' => 1], ['template']],
        ['admin.templates.archive', 'POST', ['template' => 'template'], 'admin', [], ['template']],
        ['admin.templates.unarchive', 'POST', ['template' => 'template'], 'admin', [], ['template']],
        ['admin.templates.default', 'POST', ['template' => 'template'], 'admin', [], ['template']],
        ['admin.template-assets.show', 'GET', ['asset' => 'asset'], 'admin', [], []],
        ['admin.grade-bands.edit', 'GET', ['department' => 'dept'], 'admin', [], []],
        ['admin.grade-bands.update', 'PUT', ['department' => 'dept'], 'admin', ['bands' => []], ['dept']],

        // Departments: dept admin edits own department (DepartmentPolicy::update); activate/deactivate are super admin only.
        ['admin.departments.edit', 'GET', ['department' => 'dept'], 'admin', [], []],
        ['admin.departments.update', 'PUT', ['department' => 'dept'], 'admin', ['name' => 'Renamed', 'code' => 'ZZZ'], ['dept']],
        ['admin.departments.activate', 'POST', ['department' => 'dept'], 'super', [], ['dept']],
        ['admin.departments.deactivate', 'POST', ['department' => 'dept'], 'super', [], ['dept']],

        // Staff (UserPolicy::manageStaff): super admin, or the dept admin of the faculty member's department.
        ['admin.staff.edit', 'GET', ['user' => 'staffTarget'], 'admin', [], []],
        ['admin.staff.update', 'PUT', ['user' => 'staffTarget'], 'admin', ['name' => 'Renamed'], ['staffTarget']],
        ['admin.staff.disable', 'POST', ['user' => 'staffTarget'], 'admin', [], ['staffTarget']],
        ['admin.staff.enable', 'POST', ['user' => 'staffTarget'], 'admin', [], ['staffTarget']],

        // Students: editing is super admin only (StudentController::edit/update).
        ['admin.students.edit', 'GET', ['user' => 'studentTarget'], 'super', [], []],
        ['admin.students.update', 'PUT', ['user' => 'studentTarget'], 'super', ['name' => 'Renamed'], ['studentTarget']],
    ];
}

/** Routes without a model parameter: [route, method, who may call, payload]. */
function matrixPlainRoutes(): array
{
    $staff = ['superAdmin', 'deptAdminA', 'deptAdminB', 'facultyA', 'facultyAUnassigned', 'facultyB'];
    $admins = ['superAdmin', 'deptAdminA', 'deptAdminB'];
    $super = ['superAdmin'];

    return [
        ['admin.dashboard', 'GET', $staff, []],
        ['admin.courses.index', 'GET', $staff, []],
        ['admin.courses.create', 'GET', $admins, []],
        ['admin.courses.store', 'POST', $admins, []],
        ['admin.learners.index', 'GET', $staff, []],
        ['admin.learners.export', 'GET', $staff, []],
        // Decision (phase 1): faculty see the students whose home department is theirs, read only.
        ['admin.students.index', 'GET', $staff, []],
        ['admin.certificates.index', 'GET', $staff, []],
        ['admin.templates.index', 'GET', $admins, []],
        ['admin.templates.store', 'POST', $admins, []],
        ['admin.template-assets.store', 'POST', $admins, []],
        ['admin.template-assets.logo', 'POST', $admins, []],
        ['admin.staff.index', 'GET', $admins, []],
        ['admin.staff.create', 'GET', $admins, []],
        ['admin.staff.store', 'POST', $admins, []],
        ['admin.departments.index', 'GET', $super, []],
        ['admin.departments.create', 'GET', $super, []],
        ['admin.departments.store', 'POST', $super, []],
        ['admin.students.import.form', 'GET', $super, []],
        ['admin.students.import', 'POST', $super, []],
        ['admin.students.import.template', 'GET', $super, []],
        ['admin.approvals.index', 'GET', $super, []],
        ['admin.settings.edit', 'GET', $super, []],
        ['admin.settings.update', 'PUT', $super, []],
        ['admin.settings.test-email', 'POST', $super, ['email' => 'someone@example.test']],
        ['admin.settings.retry-failed-emails', 'POST', $super, []],
        ['admin.appearance.edit', 'GET', $super, []],
        ['admin.appearance.update', 'PUT', $super, []],
        ['admin.appearance.publish', 'POST', $super, []],
        ['admin.appearance.reset', 'POST', $super, []],
        ['admin.appearance.presets.store', 'POST', $super, ['name' => 'Mine']],
        ['admin.appearance.assets.store', 'POST', $super, []],
        ['admin.audit.index', 'GET', $super, []],
    ];
}

function matrixObjectRows(): array
{
    $rows = [];
    foreach (matrixObjectRoutes() as [$route, $method, $params, $kind, $payload, $watch]) {
        foreach (['A', 'B'] as $side) {
            $rows["{$method} {$route} on {$side}"] = [$route, $method, $params, $kind, $payload, $watch, $side];
        }
    }

    return $rows;
}

function matrixResolve(MatrixWorld $w, string $prop, string $side): mixed
{
    return match ($prop) {
        'staffTarget' => $side === 'A' ? $w->facultyAUnassigned : $w->facultyB,
        'studentTarget' => $side === 'A' ? $w->studentA : $w->studentB,
        default => $w->{$prop.$side},
    };
}

/**
 * Run one request per actor against one world, each inside a savepoint that is rolled back, so an
 * allowed write cannot change what the next actor sees. Returns the list of mismatches.
 *
 * @param  array<string, string>  $expectations  actor => allow|deny
 * @param  list<string>  $watched  World property names whose rows must not change on a denied write
 * @return list<string>
 */
function matrixRun(MatrixWorld $w, string $method, string $label, callable $url, array $expectations, array $payload, array $watched = []): array
{
    $failures = [];
    foreach ($expectations as $actor => $expected) {
        DB::beginTransaction();
        $before = $w->snapshot(...$watched);
        $w->as($actor);
        $response = MatrixWorld::send($method, $url(), $payload);
        $status = $response->getStatusCode();
        $location = (string) $response->headers->get('Location');
        if ($expected === 'allow') {
            // 422 after the gate: authorised, then refused for state or input (e.g. publishing a published course).
            $ok = $status === 422 || ($status >= 200 && $status < 300) || ($status >= 300 && $status < 400 && ! str_contains($location, '/login'));
        } else {
            $ok = in_array($status, [403, 404], true);
        }
        $ok || $failures[] = "{$actor} {$method} {$label}: expected {$expected}, got {$status} {$location}";
        if ($expected === 'deny' && $method !== 'GET' && $w->snapshot(...$watched) != $before) {
            $failures[] = "{$actor} {$method} {$label}: denied but data changed";
        }
        DB::rollBack();
        auth()->logout();
    }

    return $failures;
}

it('applies the permission matrix to object routes', function (string $route, string $method, array $params, string $kind, array $payload, array $watch, string $side) {
    Mail::fake();
    $w = MatrixWorld::build();
    $actors = matrixActors($kind, $side);
    $expectations = array_merge(array_fill_keys($actors['allow'], 'allow'), array_fill_keys($actors['deny'], 'deny'));
    $watched = [];
    foreach ($watch as $prop) {
        $watched[] = match ($prop) {
            'staffTarget' => $side === 'A' ? 'facultyAUnassigned' : 'facultyB',
            'studentTarget' => $side === 'A' ? 'studentA' : 'studentB',
            default => $prop.$side,
        };
    }
    $url = fn () => route($route, array_map(fn ($prop) => matrixResolve($w, $prop, $side), $params));

    expect(matrixRun($w, $method, "{$route} on {$side}", $url, $expectations, $payload, $watched))->toBe([]);
})->with(fn () => matrixObjectRows());

it('applies the permission matrix to routes without a model', function (string $route, string $method, array $allowed, array $payload) {
    Mail::fake();
    $w = MatrixWorld::build();
    $expectations = [];
    foreach (['superAdmin', 'deptAdminA', 'deptAdminB', 'facultyA', 'facultyAUnassigned', 'facultyB'] as $actor) {
        $expectations[$actor] = in_array($actor, $allowed, true) ? 'allow' : 'deny';
    }

    expect(matrixRun($w, $method, $route, fn () => route($route), $expectations, $payload))->toBe([]);
})->with(function () {
    $rows = [];
    foreach (matrixPlainRoutes() as [$route, $method, $allowed, $payload]) {
        $rows["{$method} {$route}"] = [$route, $method, $allowed, $payload];
    }

    return $rows;
});

it('hides the appearance preview from everyone but the super admin', function (string $actor, string $expected) {
    $w = MatrixWorld::build();
    $w->as($actor);
    MatrixWorld::assertOutcome(MatrixWorld::send('GET', route('admin.appearance.preview', 'login')), $expected, "preview as {$actor}");
})->with([
    'super admin' => ['superAdmin', 'allow'],
    'dept admin A' => ['deptAdminA', 'deny'],
    'faculty A' => ['facultyA', 'deny'],
]);

it('lets only the super admin approve or reject pending sign-ups, and restore appearance versions', function (string $route, string $actor, string $expected) {
    $w = MatrixWorld::build();
    $before = $w->snapshot('pendingStudent');
    $args = str_contains($route, 'approvals') ? ['user' => $w->pendingStudent] : ['version' => $w->appearanceVersion];
    $w->as($actor);
    MatrixWorld::assertOutcome(MatrixWorld::send('POST', route($route, $args)), $expected, "{$route} as {$actor}");
    if ($expected === 'deny') {
        expect($w->snapshot('pendingStudent'))->toEqual($before);
    }
})->with(function () {
    $rows = [];
    foreach (['admin.approvals.approve', 'admin.approvals.reject', 'admin.appearance.restore'] as $route) {
        foreach (['superAdmin' => 'allow', 'deptAdminA' => 'deny', 'deptAdminB' => 'deny', 'facultyA' => 'deny', 'facultyB' => 'deny'] as $actor => $expected) {
            $rows["{$route} as {$actor}"] = [$route, $actor, $expected];
        }
    }

    return $rows;
});

it('deletes the appearance preset only for the super admin', function (string $actor, string $expected) {
    $w = MatrixWorld::build();
    $w->as($actor);
    MatrixWorld::assertOutcome(MatrixWorld::send('DELETE', route('admin.appearance.presets.destroy', 'nothing')), $expected, "preset delete as {$actor}");
})->with([
    'super admin (unknown preset is a 404)' => ['superAdmin', 'deny'],
    'dept admin' => ['deptAdminA', 'deny'],
    'faculty' => ['facultyA', 'deny'],
]);

// Every admin.* route (and the staff certificate download), picked up from the route table so new ones are swept in automatically.
function matrixAllStaffRouteNames(): array
{
    $names = [];
    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        if (str_starts_with($name, 'admin.') || $name === 'certificates.download') {
            $names[$name] = $name;
        }
    }
    ksort($names);

    return $names;
}

function matrixGenericArgs(MatrixWorld $w, string $routeName): array
{
    $route = Route::getRoutes()->getByName($routeName);
    $args = [];
    foreach ($route->parameterNames() as $param) {
        $args[$param] = match ($param) {
            'course' => $w->courseA,
            'lesson' => $w->lessonA,
            'question' => $w->questionA,
            'attempt' => $w->attemptA,
            'certificate' => $w->certificateA,
            'template' => $w->templateA,
            'asset' => $w->assetA,
            'department' => $w->deptA,
            'enrollment' => $w->enrollmentA,
            'version' => $w->appearanceVersion,
            'screen' => 'login',
            'name' => 'preset',
            'user' => str_contains($routeName, 'approvals') ? $w->pendingStudent : (str_contains($routeName, 'students') ? $w->studentA : $w->facultyAUnassigned),
        };
    }

    return $args;
}

it('answers 403 to a student and a redirect to /login to a guest on every staff route', function () {
    $w = MatrixWorld::build();
    $before = $w->snapshot();
    $failures = [];
    $count = 0;
    foreach (matrixAllStaffRouteNames() as $name) {
        $route = Route::getRoutes()->getByName($name);
        $url = route($name, matrixGenericArgs($w, $name));
        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }
            $count++;
            $w->as('studentA');
            $status = MatrixWorld::send($method, $url)->getStatusCode();
            $status === 403 || $failures[] = "student {$method} {$name} -> {$status}";
            auth()->logout();
            $guest = MatrixWorld::send($method, $url);
            ($guest->getStatusCode() === 302 && str_contains((string) $guest->headers->get('Location'), '/login')) || $failures[] = "guest {$method} {$name} -> {$guest->getStatusCode()}";
        }
    }
    expect($count)->toBeGreaterThan(90)->and($failures)->toBe([])->and($w->snapshot())->toEqual($before);
});
it('keeps a faculty member of another department out of a course they are not assigned to, even with a stale assignment', function () {
    $w = MatrixWorld::build();
    // facultyB moved to department A but still assigned to courseB (the stale assignment CoursePolicy::update ignores).
    $w->facultyB->update(['department_id' => $w->deptA->id]);
    $w->as('facultyB');
    MatrixWorld::assertOutcome(MatrixWorld::send('GET', route('admin.courses.edit', $w->courseB)), 'deny', 'stale faculty');
    MatrixWorld::assertOutcome(MatrixWorld::send('GET', route('admin.certificates.show', $w->certificateB)), 'deny', 'stale faculty cert');
});
