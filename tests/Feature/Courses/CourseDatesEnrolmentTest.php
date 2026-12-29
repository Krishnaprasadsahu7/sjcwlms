<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Carbon;

const CLOSED_TEXT = 'Enrolment for this course closed on 31 Jan 2026.';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-02-15 10:00', 'UTC'));
    $this->student = User::factory()->create();
});

function endedCourse(array $attributes = []): Course
{
    return Course::factory()->published()->dated('2026-01-01', '2026-01-31')->create($attributes);
}

it('lists an ended course in the catalogue as closed, without an enrol form', function () {
    $course = endedCourse(['title' => 'Old Course']);

    $this->actingAs($this->student)->get(route('student.catalogue'))->assertOk()
        ->assertSee(['Old Course', 'Closed'])
        ->assertDontSee(route('student.courses.enroll', $course));
});

it('shows the start date of a course that has not started and lets a student enrol', function () {
    $course = Course::factory()->published()->dated('2026-03-01', '2026-03-31')->create();

    $this->actingAs($this->student)->get(route('student.catalogue'))->assertOk()
        ->assertSee('Starts 01 Mar 2026')
        ->assertSee(route('student.courses.enroll', $course))
        ->assertDontSee('Closed');
    $this->actingAs($this->student)->post(route('student.courses.enroll', $course))
        ->assertRedirect(route('student.courses.show', $course));

    expect(Enrollment::where('course_id', $course->id)->count())->toBe(1);
});

it('refuses enrolment after the end date with a warning', function () {
    $course = endedCourse();

    $this->actingAs($this->student)->post(route('student.courses.enroll', $course))
        ->assertRedirect(route('student.courses.show', $course))
        ->assertSessionHas('status', CLOSED_TEXT)
        ->assertSessionHas('status_tone', 'warning');

    expect(Enrollment::count())->toBe(0);
});

it('shows a non-enrolled student the closed message on an ended course', function () {
    $course = endedCourse();

    $this->actingAs($this->student)->get(route('student.courses.show', $course))->assertOk()
        ->assertSee(CLOSED_TEXT)
        ->assertDontSee(route('student.courses.enroll', $course));
});

it('says it only once after a refused enrolment', function () {
    $course = endedCourse();

    $html = $this->actingAs($this->student)->followingRedirects()
        ->post(route('student.courses.enroll', $course))->assertOk()->getContent();

    expect(substr_count($html, CLOSED_TEXT))->toBe(1);
});

it('shows the closed message and no enrol link on the public preview of an ended course', function () {
    $course = endedCourse();
    Lesson::factory()->for($course)->create(['is_preview' => true, 'youtube_video_id' => 'freeVideo01']);

    $this->get(route('courses.preview', $course))->assertOk()
        ->assertSee([CLOSED_TEXT, 'Starts 01 Jan 2026', 'Ends 31 Jan 2026'])
        ->assertDontSee('Log in to enrol')
        ->assertDontSee('Create an account')
        ->assertSee('src="https://www.youtube-nocookie.com/embed/freeVideo01"', false);
});

it('keeps drafts and inactive departments hidden when they have ended', function (array $course, array $department) {
    $hidden = endedCourse([...$course, 'department_id' => Department::factory()->create($department)->id]);

    $this->get(route('courses.preview', $hidden))->assertNotFound();
    $this->actingAs($this->student)->get(route('student.courses.show', $hidden))->assertNotFound();
    $this->actingAs($this->student)->post(route('student.courses.enroll', $hidden))->assertNotFound();
})->with([
    'draft' => [['status' => 'draft'], []],
    'inactive department' => [[], ['active' => false]],
]);

it('keeps the course page of an enrolled student open', function () {
    $course = endedCourse();
    Enrollment::factory()->for($this->student)->for($course)->create();

    $this->actingAs($this->student)->get(route('student.courses.show', $course))->assertOk()
        ->assertDontSee(CLOSED_TEXT);
});

it('leaves a course without dates as before', function () {
    $course = Course::factory()->published()->create();

    $this->actingAs($this->student)->get(route('student.catalogue'))
        ->assertSee(route('student.courses.enroll', $course))
        ->assertDontSee('Closed')->assertDontSee('Starts ');
    $this->actingAs($this->student)->get(route('student.courses.show', $course))->assertOk()
        ->assertSee(route('student.courses.enroll', $course));
    $this->get(route('courses.preview', $course))->assertOk()
        ->assertDontSee('Enrolment for this course closed')->assertDontSee('Starts ')->assertDontSee('Ends ');
});
