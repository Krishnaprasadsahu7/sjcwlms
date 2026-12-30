<?php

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
    $course = ['title' => 'Edited course', 'description' => 'd', 'starts_on' => '2026-01-01', 'ends_on' => '2030-12-31'];

    return [
        // Courses: CoursePolicy. Faculty can edit/publish/archive assigned courses (design §3, "Create, edit, publish courses: courses assigned to them").
        ['admin.courses.edit', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.update', 'PUT', ['course' => 'course'], 'course', $course, ['course']],
        ['admin.courses.publish', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.archive', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.unarchive', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.faculty', 'PUT', ['course' => 'course'], 'admin', ['faculty_ids' => []], ['course']],
        ['admin.courses.learners', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.learners.export', 'GET', ['course' => 'course'], 'course', [], []],
        // Marks sheet, report card and analytics: CoursePolicy::viewLearners, like the learners list.
        ['admin.courses.marks', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.marks.export', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.marks.student', 'GET', ['course' => 'course', 'enrollment' => 'enrollment'], 'course', [], []],
        ['admin.courses.analytics', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.lessons.create', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.lessons.store', 'POST', ['course' => 'course'], 'course', $lesson, ['course']],
        ['admin.courses.lessons.reorder', 'POST', ['course' => 'course'], 'course', ['order' => []], ['course']],
        ['admin.lessons.edit', 'GET', ['lesson' => 'lesson'], 'course', [], []],
        ['admin.lessons.update', 'PUT', ['lesson' => 'lesson'], 'course', $lesson, ['lesson']],
        ['admin.lessons.destroy', 'DELETE', ['lesson' => 'lesson'], 'course', [], ['lesson']],
        // Lesson quizzes: questions and settings follow CoursePolicy::update.
        ['admin.lessons.quiz.edit', 'GET', ['lesson' => 'lesson'], 'course', [], []],
        ['admin.lessons.quiz.update', 'PUT', ['lesson' => 'lesson'], 'course', ['pass_percent' => 60, 'show_answers' => 'never'], ['lesson']],
        ['admin.lessons.quiz.results', 'GET', ['lesson' => 'lesson'], 'course', [], []],
        // CoursePolicy::resetLessonQuiz: admins only, so assigned faculty see the results but cannot reset.
        ['admin.lessons.quiz.reset', 'POST', ['lesson' => 'lesson', 'enrollment' => 'enrollment'], 'admin', [], ['enrollment']],
        ['admin.lessons.questions.create', 'GET', ['lesson' => 'lesson'], 'course', [], []],
        ['admin.lessons.questions.store', 'POST', ['lesson' => 'lesson'], 'course', ['type' => 'true_false', 'text' => 'Q?', 'correct' => 'true', 'marks' => 1], ['lesson']],
        ['admin.lessons.questions.reorder', 'POST', ['lesson' => 'lesson'], 'course', ['question_ids' => []], ['lesson']],
        ['admin.lessons.questions.import', 'POST', ['lesson' => 'lesson'], 'course', [], ['lesson']],
        ['admin.courses.questions.create', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.questions.store', 'POST', ['course' => 'course'], 'course', ['type' => 'mcq', 'text' => 'Q?'], ['course']],
        ['admin.courses.questions.import', 'POST', ['course' => 'course'], 'course', [], ['course']],
        ['admin.courses.questions.reorder', 'POST', ['course' => 'course'], 'course', ['order' => []], ['course']],
        ['admin.questions.edit', 'GET', ['question' => 'question'], 'course', [], []],
        ['admin.questions.update', 'PUT', ['question' => 'question'], 'course', ['type' => 'mcq', 'text' => 'Changed?'], ['question']],
        ['admin.questions.destroy', 'DELETE', ['question' => 'question'], 'course', [], ['question']],
        ['admin.questions.accept-answer', 'POST', ['question' => 'question'], 'course', ['answer' => 'x'], ['question']],
        ['admin.courses.quiz.edit', 'GET', ['course' => 'course'], 'course', [], []],
        ['admin.courses.quiz.update', 'PUT', ['course' => 'course'], 'course', ['pass_percent' => 60], ['course']],
        // The final quiz switch is for admins only (CoursePolicy::manageQuizRules).
        ['admin.courses.quiz.final', 'PUT', ['course' => 'course'], 'admin', ['final_quiz_required' => 0], ['course']],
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
        // Quick HoD signature card: a new version of the department's default template.
        ['admin.templates.hod-signature', 'POST', ['department' => 'dept'], 'admin', ['hod_name' => 'Dr Matrix'], ['dept', 'template']],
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
        ['admin.questions.import.template', 'GET', $staff, []],
        ['admin.learners.export', 'GET', $staff, []],
        // Decision (phase 1): faculty see the students whose home department is theirs, read only.
        ['admin.students.index', 'GET', $staff, []],
        ['admin.certificates.index', 'GET', $staff, []],
        ['admin.templates.index', 'GET', $admins, []],
        ['admin.templates.store', 'POST', $admins, []],
        ['admin.template-assets.store', 'POST', $admins, []],
        ['admin.template-assets.logo', 'POST', $admins, []],
        // The college-wide Principal signature: seen by everyone who designs certificates, set by the super admin only.
        ['admin.principal-signature.show', 'GET', $admins, []],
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
        ['admin.settings.principal-signature.update', 'POST', $super, ['name' => 'Dr Matrix']],
        // Last of the Principal rows: an allowed remove deletes the file, which the savepoint does not bring back.
        ['admin.settings.principal-signature.destroy', 'DELETE', $super, []],
        ['admin.appearance.edit', 'GET', $super, []],
        ['admin.appearance.update', 'PUT', $super, []],
        ['admin.appearance.publish', 'POST', $super, []],
        ['admin.appearance.reset', 'POST', $super, []],
        ['admin.appearance.presets.store', 'POST', $super, ['name' => 'Mine']],
        ['admin.appearance.assets.store', 'POST', $super, []],
        ['admin.audit.index', 'GET', $super, []],
    ];
}

function matrixResolve(MatrixWorld $w, string $prop, string $side): mixed
{
    return match ($prop) {
        'staffTarget' => $side === 'A' ? $w->facultyAUnassigned : $w->facultyB,
        'studentTarget' => $side === 'A' ? $w->studentA : $w->studentB,
        default => $w->{$prop.$side},
    };
}

/** @return list<string> */
function matrixObjectFailures(MatrixWorld $w): array
{
    $failures = [];
    foreach (matrixObjectRoutes() as [$route, $method, $params, $kind, $payload, $watch]) {
        foreach (['A', 'B'] as $side) {
            $actors = matrixActors($kind, $side);
            $expectations = array_merge(array_fill_keys($actors['allow'], 'allow'), array_fill_keys($actors['deny'], 'deny'));
            $watched = array_map(fn ($prop) => match ($prop) {
                'staffTarget' => $side === 'A' ? 'facultyAUnassigned' : 'facultyB',
                'studentTarget' => $side === 'A' ? 'studentA' : 'studentB',
                default => $prop.$side,
            }, $watch);
            $url = fn () => route($route, array_map(fn ($prop) => matrixResolve($w, $prop, $side), $params));
            $failures = array_merge($failures, $w->run($method, "{$route} on {$side}", $url, $expectations, $payload, $watched));
        }
    }

    return $failures;
}

/** @return list<string> */
function matrixPlainFailures(MatrixWorld $w): array
{
    $failures = [];
    foreach (matrixPlainRoutes() as [$route, $method, $allowed, $payload]) {
        $expectations = [];
        foreach (['superAdmin', 'deptAdminA', 'deptAdminB', 'facultyA', 'facultyAUnassigned', 'facultyB'] as $actor) {
            $expectations[$actor] = in_array($actor, $allowed, true) ? 'allow' : 'deny';
        }
        $failures = array_merge($failures, $w->run($method, $route, fn () => route($route), $expectations, $payload));
    }

    return $failures;
}

/** @return list<string> */
function matrixSpecialFailures(MatrixWorld $w): array
{
    $superOnly = ['superAdmin' => 'allow', 'deptAdminA' => 'deny', 'deptAdminB' => 'deny', 'facultyA' => 'deny', 'facultyB' => 'deny'];
    $failures = $w->run('GET', 'admin.appearance.preview', fn () => route('admin.appearance.preview', 'dashboard'), $superOnly, []);
    foreach (['admin.approvals.approve', 'admin.approvals.reject'] as $route) {
        $failures = array_merge($failures, $w->run('POST', $route, fn () => route($route, $w->pendingStudent), $superOnly, [], ['pendingStudent']));
    }
    $failures = array_merge($failures, $w->run('POST', 'admin.appearance.restore', fn () => route('admin.appearance.restore', $w->appearanceVersion), $superOnly, []));
    // Unknown preset: the super admin gets 404, everyone else 403/404; none may change data.
    $failures = array_merge($failures, $w->run('DELETE', 'admin.appearance.presets.destroy', fn () => route('admin.appearance.presets.destroy', 'nothing'), array_fill_keys(array_keys($superOnly), 'deny'), []));

    return $failures;
}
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
            'screen' => 'dashboard',
            'name' => 'preset',
            'user' => str_contains($routeName, 'approvals') ? $w->pendingStudent : (str_contains($routeName, 'students') ? $w->studentA : $w->facultyAUnassigned),
        };
    }

    return $args;
}

/** @return list<string> */
function matrixSweepFailures(MatrixWorld $w): array
{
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
            $status === 403 || $failures[] = "studentA {$method} {$name}: expected 403, got {$status}";
            auth()->logout();
            $guest = MatrixWorld::send($method, $url);
            ($guest->getStatusCode() === 302 && str_contains((string) $guest->headers->get('Location'), '/login')) || $failures[] = "guest {$method} {$name}: expected redirect to /login, got {$guest->getStatusCode()}";
        }
    }
    $count > 90 || $failures[] = "sweep only saw {$count} routes";

    return $failures;
}

/** @return list<string> */
function matrixStaleFailures(MatrixWorld $w): array
{
    // facultyB moved to department A but still assigned to courseB (the stale assignment CoursePolicy::update ignores).
    $original = $w->facultyB->department_id;
    $w->facultyB->update(['department_id' => $w->deptA->id]);
    $failures = $w->run('GET', 'courses.edit (stale faculty)', fn () => route('admin.courses.edit', $w->courseB), ['facultyB' => 'deny'], []);
    $failures = array_merge($failures, $w->run('GET', 'certificates.show (stale faculty)', fn () => route('admin.certificates.show', $w->certificateB), ['facultyB' => 'deny'], []));
    $w->facultyB->forceFill(['department_id' => $original])->syncOriginal();

    return $failures;
}

it('applies the permission matrix to the staff area (one world, a savepoint per actor)', function () {
    Mail::fake();
    config(['app.debug' => false]); // 422 aborts then render the plain error view instead of the slow debug page
    $w = MatrixWorld::build();
    $before = $w->snapshot();

    $failures = [];
    foreach (['matrixObjectFailures', 'matrixPlainFailures', 'matrixSpecialFailures', 'matrixStaleFailures', 'matrixSweepFailures'] as $section) {
        DB::beginTransaction();
        $failures = array_merge($failures, $section($w));
        DB::rollBack();
        auth()->logout();
    }

    expect($failures)->toBe([])->and($w->snapshot())->toEqual($before);
});
