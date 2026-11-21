<?php

use App\Enums\CourseStatus;
use App\Enums\Role;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;

/** Asserts the rendered stat card for $label shows exactly $count. */
function expectStat(string $html, string $label, int $count): void
{
    expect($html)->toMatch('/>\s*'.$count.'\s*<\/span>\s*<span[^>]*>\s*'.preg_quote($label, '/').'\s*<\/span>/');
}

it('shows a student their courses and counts', function () {
    $s = User::factory()->create();
    foreach (['A1', 'A2'] as $t) {
        Enrollment::factory()->for($s)->for(Course::factory()->published()->create(['title' => "Open $t"]))->create();
    }
    foreach (['B1', 'B2', 'B3'] as $t) {
        Enrollment::factory()->for($s)->for(Course::factory()->published()->create(['title' => "Done $t"]))->create(['completed_lessons_at' => now()]);
    }
    $html = $this->actingAs($s)->get(route('student.dashboard'))->assertOk()
        ->assertSee('Open A1')->assertSee('Done B3')->getContent();
    expectStat($html, 'Courses in progress', 2);
    expectStat($html, 'Courses completed', 3);
});

it('excludes draft enrolments but keeps archived and inactive-department ones', function () {
    $s = User::factory()->create();
    $mk = fn (string $title, $status, ?Department $d = null) => Enrollment::factory()->for($s)->for(
        Course::factory()->for($d ?? Department::factory()->create())->create(['title' => $title, 'status' => $status])
    )->create();
    $mk('Visible Published', CourseStatus::Published);
    $mk('Visible Archived', CourseStatus::Archived);
    $mk('Visible Inactive Dept', CourseStatus::Published, Department::factory()->create(['active' => false]));
    $mk('Hidden Draft', CourseStatus::Draft);
    $html = $this->actingAs($s)->get(route('student.dashboard'))
        ->assertSee('Visible Published')->assertSee('Visible Archived')->assertSee('Visible Inactive Dept')
        ->assertDontSee('Hidden Draft')->getContent();
    expectStat($html, 'Courses in progress', 3);
    expectStat($html, 'Courses completed', 0);
});

it('shows an empty state linking to the catalogue', function () {
    $this->actingAs(User::factory()->create())->get(route('student.dashboard'))
        ->assertSee('No courses yet')->assertSee(route('student.catalogue'))->assertDontSee('Coming soon');
});

it('shows staff a scoped course count', function () {
    $d = Department::factory()->create();
    Course::factory()->for($d)->count(3)->create();
    Course::factory()->count(2)->create();
    $html = $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.dashboard'))->getContent();
    expectStat($html, 'Courses', 3);
});

it('scopes visible courses by role', function () {
    $d = Department::factory()->create();
    $mine = Course::factory()->for($d)->create();
    Course::factory()->for($d)->create();
    Course::factory()->count(2)->create();
    $faculty = User::factory()->faculty($d)->create();
    $mine->faculty()->attach($faculty);

    expect(Course::visibleTo(User::factory()->create(['role' => Role::SuperAdmin, 'department_id' => null]))->count())->toBe(4)
        ->and(Course::visibleTo(User::factory()->deptAdmin($d)->create())->count())->toBe(2)
        ->and(Course::visibleTo($faculty)->count())->toBe(1)
        ->and(Course::visibleTo(User::factory()->create(['role' => Role::DeptAdmin, 'department_id' => null]))->count())->toBe(0);
});

it('seeds sample courses without network access', function () {
    $this->seed();
    expect(Course::count())->toBe(2)->and(Lesson::count())->toBe(4)->and(Enrollment::count())->toBe(1);
});

it('seeds idempotently', function () {
    $this->seed();
    $users = User::count();
    $this->seed();
    expect(Course::count())->toBe(2)->and(Lesson::count())->toBe(4)->and(Enrollment::count())->toBe(1)->and(User::count())->toBe($users);
});
