<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->dept = Department::factory()->create(['default_watch_percent' => 80]);
    $this->course = Course::factory()->for($this->dept)->published()->create();
    $this->lesson = Lesson::factory()->for($this->course)->video(100)->create(['position' => 1]);
    $this->student = User::factory()->create();
    $this->enrollment = Enrollment::factory()->for($this->student)->for($this->course)->create();
    $this->travelTo(now()->startOfMinute());
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertOk();
});

// Typed mixed (not array) so a malformed payload such as 'nope' reaches the server and gets a 422.
$beat = fn (mixed $intervals) => test()->actingAs(test()->student)->postJson(route('student.lessons.progress', test()->lesson), ['intervals' => $intervals]);

it('counts only unique seconds played, ignoring seeks and replays', function () use ($beat) {
    $this->travel(30)->seconds();
    $beat([[0, 20], [0, 20], [90, 95]])->assertOk()->assertJson(['percent' => 25, 'completed' => false]);
    expect($this->enrollment->progressFor($this->lesson)->watched_seconds)->toBe(25);
});

it('rejects a heartbeat claiming more than 2x real time and saves nothing', function () use ($beat) {
    $this->travel(10)->seconds();
    $beat([[0, 100]])->assertStatus(422);
    expect($this->enrollment->progressFor($this->lesson)->watched_seconds)->toBe(0);
    $beat([[0, 25]])->assertOk();   // 25 <= 2*10+5
});

it('completes the lesson at the required percent and the course when all lessons are done', function () use ($beat) {
    foreach ([[0, 40], [40, 80]] as $chunk) {
        $this->travel(40)->seconds();
        $res = $beat([$chunk]);
    }
    $res->assertJson(['percent' => 80, 'completed' => true, 'course_completed' => true]);
    expect($this->enrollment->fresh()->completed_lessons_at)->not->toBeNull();
});

it('caps at the video length and keeps completion when the percent is raised later', function () use ($beat) {
    $this->travel(120)->seconds();
    $beat([[0, 500]])->assertJson(['percent' => 100, 'completed' => true]);
    $this->course->update(['watch_percent' => 100]);
    $this->lesson->update(['video_duration_seconds' => 1000]);
    $this->travel(60)->seconds();
    $beat([[100, 110]])->assertJson(['completed' => true]);
});

it('keeps course completion when a lesson is added afterwards', function () use ($beat) {
    $this->travel(120)->seconds();
    $beat([[0, 100]]);
    Lesson::factory()->for($this->course)->video(50)->create(['position' => 2]);
    expect($this->enrollment->fresh()->completed_lessons_at)->not->toBeNull();
});

it('completes text lessons with mark as read only', function () {
    $text = Lesson::factory()->for($this->course)->textOnly()->create(['position' => 2]);
    // Strict lesson order: the video lesson before it is finished first.
    $this->enrollment->progressFor($this->lesson)->update(['completed_at' => now()]);
    $this->actingAs($this->student)->get(route('student.lessons.show', $text))->assertOk();
    $this->actingAs($this->student)->postJson(route('student.lessons.progress', $text), ['intervals' => [[0, 5]]])->assertStatus(422);
    $this->actingAs($this->student)->post(route('student.lessons.read', $text))->assertRedirect();
    expect($this->enrollment->progressFor($text)->completed_at)->not->toBeNull();
});

it('blocks lessons of courses the student is not enrolled in, and drafts', function () {
    $other = Lesson::factory()->for(Course::factory()->published()->create())->video()->create();
    $this->actingAs($this->student)->get(route('student.lessons.show', $other))->assertNotFound();
    $this->actingAs($this->student)->postJson(route('student.lessons.progress', $other), ['intervals' => [[0, 5]]])->assertNotFound();
    $this->course->update(['status' => 'draft']);
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertNotFound();
});

it('validates heartbeat payloads', function () use ($beat) {
    $beat([[5, 2]])->assertStatus(422);
    $beat(array_fill(0, 51, [0, 1]))->assertStatus(422);
    $beat('nope')->assertStatus(422);
});

it('serves notes pdfs only to enrolled students and course staff', function () {
    Storage::fake('local');
    Storage::disk('local')->put('lesson-notes/n.pdf', '%PDF-1.4');
    $this->lesson->update(['notes_pdf_path' => 'lesson-notes/n.pdf']);
    $this->actingAs($this->student)->get(route('lessons.notes', $this->lesson))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('lessons.notes', $this->lesson))->assertNotFound();
    $this->actingAs(User::factory()->deptAdmin($this->dept)->create())->get(route('lessons.notes', $this->lesson))->assertOk();
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())->get(route('lessons.notes', $this->lesson))->assertForbidden();
});

it('completes the course on the course page once the unfinished lesson is deleted', function () use ($beat) {
    $second = Lesson::factory()->for($this->course)->video(100)->create(['position' => 2]);
    $this->travel(120)->seconds();
    $beat([[0, 100]])->assertJson(['completed' => true, 'course_completed' => false]);
    $second->delete();
    expect($this->enrollment->fresh()->completed_lessons_at)->toBeNull();
    $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk();
    expect($this->enrollment->fresh()->completed_lessons_at)->not->toBeNull();
});

it('completes the lesson and course on the lesson page when the required percent is lowered', function () use ($beat) {
    $this->travel(60)->seconds();
    $beat([[0, 75]])->assertJson(['percent' => 75, 'completed' => false]);
    $this->course->update(['watch_percent' => 70]);
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertOk();
    expect($this->enrollment->progressFor($this->lesson)->completed_at)->not->toBeNull()
        ->and($this->enrollment->fresh()->completed_lessons_at)->not->toBeNull();
});

it('keeps the heartbeat clock on a quick reload so the closing beacon still counts', function () use ($beat) {
    $this->travel(10)->seconds();
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertOk();
    $this->travel(5)->seconds();
    $beat([[0, 30]])->assertOk();   // 30 <= 2*15+5, measured from the first open
});

it('resets the heartbeat clock when the student returns after a long absence', function () use ($beat) {
    $this->travel(100)->seconds();
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertOk();
    $this->travel(5)->seconds();
    $beat([[0, 30]])->assertStatus(422);   // 30 > 2*5+5
});

it('opens a lesson whose progress row already exists without error', function () {
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))->assertOk();
    $text = Lesson::factory()->for($this->course)->textOnly()->create(['position' => 2]);
    $this->enrollment->progress()->create(['lesson_id' => $text->id, 'watched_intervals' => []]);
    $this->actingAs($this->student)->post(route('student.lessons.read', $text))->assertRedirect();
    expect($this->enrollment->progress()->where('lesson_id', $text->id)->count())->toBe(1);
});

it('never sets the player heartbeat below 15 seconds', function () {
    config(['services.watch.heartbeat_seconds' => 5]);
    $this->actingAs($this->student)->get(route('student.lessons.show', $this->lesson))
        ->assertSee('data-heartbeat-seconds="15"', false);
});
