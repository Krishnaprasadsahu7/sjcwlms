<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;

beforeEach(fn () => $this->student = User::factory()->create());

it('shows the catalogue with filters and search', function () {
    $d = Department::factory()->create(['name' => 'Anatomy']);
    Course::factory()->for($d)->published()->create(['title' => 'Bones Basics']);
    Course::factory()->published()->create(['title' => 'Heart Health']);
    Course::factory()->for($d)->create(['title' => 'Draft Course']);
    $this->actingAs($this->student)->get(route('student.catalogue'))->assertSee('Bones Basics')->assertSee('Heart Health')->assertDontSee('Draft Course');
    $this->actingAs($this->student)->get(route('student.catalogue', ['department' => $d->id]))->assertSee('Bones Basics')->assertDontSee('Heart Health');
    $this->actingAs($this->student)->get(route('student.catalogue', ['q' => 'heart']))->assertSee('Heart Health')->assertDontSee('Bones Basics');
});

it('enrols once and redirects to the course page', function () {
    $c = Course::factory()->published()->create();
    $this->actingAs($this->student)->post(route('student.courses.enroll', $c))->assertRedirect(route('student.courses.show', $c));
    $this->actingAs($this->student)->post(route('student.courses.enroll', $c));
    expect(Enrollment::where('user_id', $this->student->id)->count())->toBe(1);
});

it('refuses enrolment in closed courses', function (array $course, array $dept) {
    $c = Course::factory()->for(Department::factory()->create($dept))->create($course);
    $this->actingAs($this->student)->post(route('student.courses.enroll', $c))->assertNotFound();
})->with([
    'draft' => [['status' => 'draft'], []],
    'archived' => [['status' => 'archived'], []],
    'inactive department' => [['status' => 'published'], ['active' => false]],
]);

it('lets enrolled students keep studying an archived course', function () {
    $c = Course::factory()->published()->create();
    Enrollment::factory()->for($this->student)->for($c)->create();
    $c->update(['status' => 'archived']);
    $this->actingAs($this->student)->get(route('student.courses.show', $c))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('student.courses.show', $c))->assertNotFound();
});

it('shows lesson progress on the course page and in my courses', function () {
    $c = Course::factory()->published()->create(['title' => 'Course A']);
    [$l1] = Lesson::factory()->for($c)->video(100)->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $e = Enrollment::factory()->for($this->student)->for($c)->create();
    LessonProgress::factory()->for($e)->for($l1)->create(['percent_watched' => 100, 'completed_at' => now()]);
    $this->actingAs($this->student)->get(route('student.courses.show', $c))->assertSee('1 of 2 lessons');
    $this->actingAs($this->student)->get(route('student.courses.index'))->assertSee('Course A')->assertSee('50%');
});

it("lists in-progress courses before completed ones in my courses", function () {
    $done = Course::factory()->published()->create(["title" => "A Done"]);
    $ongoing = Course::factory()->published()->create(["title" => "Z Ongoing"]);
    Enrollment::factory()->for($this->student)->for($done)->create(["completed_lessons_at" => now()]);
    Enrollment::factory()->for($this->student)->for($ongoing)->create();
    $this->actingAs($this->student)->get(route("student.courses.index"))->assertSeeInOrder(["Z Ongoing", "A Done"]);
});

it('keeps staff out of student routes', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('student.catalogue'))->assertForbidden();
});
