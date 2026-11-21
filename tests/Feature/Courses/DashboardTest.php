<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;

it('shows a student their courses and counts', function () {
    $s = User::factory()->create();
    $c = Course::factory()->published()->create(['title' => 'Course A']);
    Enrollment::factory()->for($s)->for($c)->create();
    Enrollment::factory()->for($s)->for(Course::factory()->published()->create(['title' => 'Course B']))->create(['completed_lessons_at' => now()]);
    $this->actingAs($s)->get(route('student.dashboard'))->assertSee('Course A')->assertSee('Course B')->assertSeeInOrder(['1', 'Courses in progress'])->assertSeeInOrder(['1', 'Courses completed']);
});

it('shows staff a scoped course count', function () {
    $d = Department::factory()->create();
    Course::factory()->for($d)->count(2)->create();
    Course::factory()->create();
    $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.dashboard'))->assertSeeInOrder(['2', 'Courses']);
});

it('seeds sample courses without network access', function () {
    $this->seed();
    expect(Course::count())->toBe(2)->and(Lesson::count())->toBe(4)->and(Enrollment::count())->toBe(1);
});
