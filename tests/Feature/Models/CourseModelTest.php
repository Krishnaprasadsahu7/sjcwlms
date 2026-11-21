<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;

it('falls back to the department watch percent', function () {
    $d = Department::factory()->create(['default_watch_percent' => 70]);
    expect(Course::factory()->for($d)->create(['watch_percent' => null])->requiredWatchPercent())->toBe(70)
        ->and(Course::factory()->for($d)->create(['watch_percent' => 0])->requiredWatchPercent())->toBe(0);
});

it('lists only published courses of active departments in the catalogue', function () {
    $active = Department::factory()->create();
    $inactive = Department::factory()->create(['active' => false]);
    $ok = Course::factory()->for($active)->published()->create();
    Course::factory()->for($active)->create();                    // draft
    Course::factory()->for($active)->create(['status' => 'archived']);
    Course::factory()->for($inactive)->published()->create();
    expect(Course::catalogue()->pluck('id')->all())->toBe([$ok->id]);
});

it('orders lessons by position and renders notes without raw html', function () {
    $c = Course::factory()->create();
    Lesson::factory()->for($c)->create(['position' => 2, 'title' => 'B']);
    Lesson::factory()->for($c)->create(['position' => 1, 'title' => 'A', 'notes_text' => "**Bold** <script>x</script>"]);
    expect($c->lessons->pluck('title')->all())->toBe(['A', 'B'])
        ->and($c->lessons->first()->notesHtml())->toContain('<strong>Bold</strong>')->not->toContain('<script>');
});

it('enforces one enrollment per student per course', function () {
    $e = Enrollment::factory()->create();
    expect(fn () => Enrollment::factory()->for($e->user)->for($e->course)->create())
        ->toThrow(\Illuminate\Database\QueryException::class);
});

it('builds progress through the factory in both forms', function () {
    $lesson = Lesson::factory()->video(300)->create();
    $enrollment = Enrollment::factory()->for($lesson->course)->create();
    $a = LessonProgress::factory()->for($enrollment)->for($lesson)->create(['watched_intervals' => [[0, 10]]]);
    expect($a->watched_intervals)->toBe([[0, 10]])
        ->and($enrollment->progressFor($lesson)->id)->toBe($a->id)
        ->and($lesson->hasVideo())->toBeTrue();

    $b = LessonProgress::factory()->for($lesson)->create(['completed_at' => now()]);
    expect($b->enrollment->course_id)->toBe($lesson->course_id)
        ->and($b->completed_at)->not->toBeNull()
        ->and($b->enrollment->completedLessonCount())->toBe(1);
});

it('treats a text-only lesson as having no video', function () {
    expect(Lesson::factory()->textOnly()->create()->hasVideo())->toBeFalse();
});
