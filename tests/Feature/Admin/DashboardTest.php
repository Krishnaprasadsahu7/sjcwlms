<?php

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\DashboardStats;

function dashboardEnrol(Course $course, array $attrs = []): Enrollment
{
    return Enrollment::factory()->create(['course_id' => $course->id, 'user_id' => User::factory()->student()->create()->id] + $attrs);
}

function dashboardAttempt(Enrollment $e, bool $passed, array $attrs = []): QuizAttempt
{
    return QuizAttempt::factory()->for($e)->create(['submitted_at' => now(), 'passed' => $passed] + $attrs);
}

it('counts only the dept admin’s own department', function () {
    $phar = Department::factory()->create(['code' => 'PHAR']);
    $anat = Department::factory()->create(['code' => 'ANAT']);
    $pc = Course::factory()->published()->for($phar)->create();
    $ac = Course::factory()->published()->for($anat)->create();

    $e1 = dashboardEnrol($pc, ['completed_lessons_at' => now(), 'passed_at' => now()]);
    $e2 = dashboardEnrol($pc, ['completed_lessons_at' => now()]);
    dashboardEnrol($pc, ['created_at' => now()->subDays(10), 'enrolled_at' => now()->subDays(10)]);
    Certificate::factory()->create(['user_id' => $e1->user_id, 'course_id' => $pc->id]);
    Certificate::factory()->revoked()->create(['user_id' => $e2->user_id, 'course_id' => $pc->id]);

    $a1 = dashboardEnrol($ac, ['completed_lessons_at' => now(), 'passed_at' => now()]);
    dashboardEnrol($ac);
    dashboardEnrol($ac);
    dashboardEnrol($ac);
    Certificate::factory()->create(['user_id' => $a1->user_id, 'course_id' => $ac->id]);

    $stats = DashboardStats::for(User::factory()->deptAdmin($phar)->create());

    expect($stats['enrolments'])->toBe(3)
        ->and($stats['new_enrolments_7d'])->toBe(2)
        ->and($stats['completed'])->toBe(2)
        ->and($stats['passed'])->toBe(1)
        ->and($stats['certificates'])->toBe(1)
        ->and($stats['top_courses'])->toHaveCount(1)
        ->and($stats['top_courses'][0]->is($pc))->toBeTrue()
        ->and($stats['top_courses'][0]->learners_count)->toBe(3)
        ->and($stats['top_courses'][0]->completed_count)->toBe(2)
        ->and($stats['top_courses'][0]->passed_count)->toBe(1);
});

it('limits faculty to assigned courses', function () {
    $d = Department::factory()->create();
    $mine = Course::factory()->published()->for($d)->create();
    $other = Course::factory()->published()->for($d)->create();
    dashboardEnrol($mine);
    dashboardEnrol($other);
    dashboardEnrol($other);
    $faculty = User::factory()->faculty($d)->create();
    $mine->faculty()->attach($faculty);

    $stats = DashboardStats::for($faculty);

    expect($stats['enrolments'])->toBe(1)
        ->and($stats['top_courses'])->toHaveCount(1)
        ->and($stats['top_courses'][0]->is($mine))->toBeTrue();
});

it('computes the pass rate from current attempts', function () {
    $d = Department::factory()->create();
    $course = Course::factory()->published()->for($d)->create();
    $admin = User::factory()->deptAdmin($d)->create();
    expect(DashboardStats::for($admin)['pass_rate'])->toBeNull();

    $e = dashboardEnrol($course, ['attempts_reset_at' => now()->subHour()]);
    dashboardAttempt($e, true, ['started_at' => now()->subMinutes(10)]);
    dashboardAttempt($e, true, ['started_at' => now()->subMinutes(9)]);
    dashboardAttempt($e, false, ['started_at' => now()->subMinutes(8)]);
    dashboardAttempt($e, true, ['started_at' => now()->subHours(3)]); // before the reset: ignored
    QuizAttempt::factory()->for($e)->create(['started_at' => now()->subMinutes(5)]); // still open: ignored

    expect(DashboardStats::for($admin)['pass_rate'])->toBe(67);
});

it('lists flagged videos on the dashboard', function () {
    $phar = Department::factory()->create();
    $anat = Department::factory()->create();
    $pc = Course::factory()->published()->for($phar)->create();
    $ac = Course::factory()->published()->for($anat)->create();
    $mine = Lesson::factory()->for($pc)->create(['title' => 'Pharmacokinetics intro', 'video_status' => 'unavailable']);
    Lesson::factory()->for($ac)->create(['title' => 'Anatomy secret clip', 'video_status' => 'unavailable']);
    Lesson::factory()->for($pc)->create(['title' => 'Healthy lesson']);

    $this->actingAs(User::factory()->deptAdmin($phar)->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Videos need attention')
        ->assertSee('Pharmacokinetics intro')
        ->assertSee(route('admin.lessons.edit', $mine), false)
        ->assertDontSee('Anatomy secret clip')
        ->assertDontSee('Healthy lesson')
        ->assertDontSee('Roadmap');
});

it('hides the videos card when nothing is flagged', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->deptAdmin($d)->create())
        ->get(route('admin.dashboard'))->assertOk()->assertDontSee('Videos need attention');
});

it('shows the top courses table linking to learners', function () {
    $d = Department::factory()->create();
    $course = Course::factory()->published()->for($d)->create();
    dashboardEnrol($course);

    $this->actingAs(User::factory()->deptAdmin($d)->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(route('admin.courses.learners', $course), false);
});
