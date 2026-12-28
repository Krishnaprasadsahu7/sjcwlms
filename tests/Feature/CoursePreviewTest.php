<?php

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Department;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

function previewCourse(array $attributes = []): Course
{
    return Course::factory()->published()->create(['title' => 'Cardiac Care', ...$attributes]);
}

function previewLesson(Course $course, int $position, array $attributes = []): Lesson
{
    return Lesson::factory()->for($course)->create([
        'position' => $position, 'title' => "Lesson number {$position}", ...$attributes,
    ]);
}

/** The course content row of one lesson. */
function lessonRow(string $html, Lesson $lesson): string
{
    preg_match('/<li[^>]*data-lesson="'.$lesson->id.'".*?<\/li>/s', $html, $m);

    return $m[0] ?? '';
}

it('shows a guest the header, every lesson, locks and the preview embed', function () {
    $dept = Department::factory()->create(['name' => 'Cardiology']);
    $course = previewCourse(['department_id' => $dept->id, 'description' => 'All about the heart.']);
    $course->faculty()->attach(User::factory()->faculty($dept)->create(['name' => 'Asha Verma']));
    $free = previewLesson($course, 1, ['is_preview' => true, 'youtube_video_id' => 'freeVideo01', 'video_duration_seconds' => 75]);
    $locked = previewLesson($course, 2, ['youtube_video_id' => 'paidVideo02', 'video_duration_seconds' => 600]);
    $notes = previewLesson($course, 3, ['is_preview' => true, 'youtube_video_id' => null, 'video_duration_seconds' => null]);

    $html = $this->get(route('courses.preview', $course))->assertOk()
        ->assertSee(['Cardiac Care', 'All about the heart.', 'Cardiology', 'Asha Verma', '3 lessons'])
        ->assertSee(['Lesson number 1', 'Lesson number 2', 'Lesson number 3'])
        ->assertSee('src="https://www.youtube-nocookie.com/embed/freeVideo01"', false)
        ->assertDontSee('paidVideo02')
        ->assertDontSee('Quiz + certificate')
        ->getContent();

    expect(lessonRow($html, $free))->toContain('data-video="freeVideo01"')->toContain('1:15')->toContain('Preview')->not->toContain('Log in to watch')
        ->and(lessonRow($html, $locked))->toContain('Log in to watch')->toContain('10:00')->not->toContain('data-video=')
        // Notes are never public, ticked or not.
        ->and(lessonRow($html, $notes))->toContain('Log in to read')->not->toContain('Log in to watch')->not->toContain('data-video=');
    expect(lessonRow($html, $free))->toContain('aria-label="Preview: Lesson number 1"');
});

it('returns 404 for drafts, archived courses and inactive departments', function () {
    $draft = Course::factory()->create();
    $archived = Course::factory()->create(['status' => CourseStatus::Archived]);
    $closed = previewCourse(['department_id' => Department::factory()->create(['active' => false])->id]);

    foreach ([$draft, $archived, $closed] as $course) {
        $this->get(route('courses.preview', $course))->assertNotFound();
    }
    $this->get('/courses/no-such-course')->assertNotFound();
});

it('never shows notes, PDFs or quiz questions, only that a quiz exists', function () {
    $course = previewCourse();
    $lesson = previewLesson($course, 1, ['is_preview' => true, 'notes_text' => 'SECRET-NOTES-TEXT', 'notes_pdf_path' => 'lessons/pdfs/secret.pdf']);
    $plain = previewLesson($course, 2);
    Question::factory()->for($course)->create(['lesson_id' => $lesson->id, 'text' => 'SECRET-LESSON-QUESTION']);
    Question::factory()->for($course)->create(['text' => 'SECRET-COURSE-QUESTION']);

    $html = $this->get(route('courses.preview', $course))->assertOk()
        ->assertSee('Quiz + certificate')
        ->assertDontSee('SECRET-')->assertDontSee('secret.pdf')->assertDontSee(route('lessons.notes', $lesson))
        ->getContent();

    expect(lessonRow($html, $lesson))->toMatch('/>\s*Quiz\s*</')
        ->and(lessonRow($html, $plain))->not->toMatch('/>\s*Quiz\s*</');
});

it('shows a log in panel instead of a player when no lesson can be previewed', function () {
    $course = previewCourse();
    previewLesson($course, 1);
    previewLesson($course, 2, ['is_preview' => true, 'youtube_video_id' => null]);

    $this->get(route('courses.preview', $course))->assertOk()
        ->assertSee('Log in to start watching')
        ->assertDontSee('youtube-nocookie.com/embed');
});

it('takes a guest to the student course page after logging in from the preview', function () {
    $course = previewCourse();
    Settings::set('signup_enabled', true);
    $url = route('student.courses.show', $course);
    $this->get(route('courses.preview', $course))->assertSee('href="'.$url.'"', false)
        ->assertSee(['Log in to enrol', 'Create an account']);

    $this->get($url)->assertRedirect(route('login'));
    $student = User::factory()->student()->create();
    $this->post('/login', ['email' => $student->email, 'password' => 'password'])->assertRedirect($url);
});

it('offers students the course and course managers the admin page', function () {
    $course = previewCourse();
    $page = route('courses.preview', $course);
    $student = 'href="'.route('student.courses.show', $course).'"';
    $admin = 'href="'.route('admin.courses.edit', $course).'"';

    $this->actingAs(User::factory()->student()->create())->get($page)->assertOk()
        ->assertSee('Go to course')->assertSee($student, false)->assertDontSee('Log in to')->assertDontSee($admin, false);
    $this->actingAs(User::factory()->deptAdmin($course->department)->create())->get($page)->assertOk()
        ->assertSee('Open in admin')->assertSee($admin, false)->assertDontSee($student, false);
    $this->actingAs(User::factory()->faculty(Department::factory()->create())->create())->get($page)->assertOk()
        ->assertDontSee('Open in admin')->assertDontSee('Go to course')->assertDontSee($student, false);
});

it('has no inline handlers or unnonced scripts and does not query per lesson', function () {
    $course = previewCourse();
    foreach (range(1, 12) as $i) {
        previewLesson($course, $i, ['is_preview' => true, 'title' => "It's \"lesson\" {$i}"]);
    }

    DB::enableQueryLog();
    $html = $this->get(route('courses.preview', $course))->assertOk()->getContent();
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(15);

    expect($html)->not->toMatch('/\son[a-z]+\s*=\s*["\']/i')->not->toContain('javascript:')
        ->not->toMatch('/<script\b(?![^>]*\s(?:src|nonce)\s*=)[^>]*>/i');
});

it('ticks exactly the first lesson of every course when backfilling', function () {
    [$a, $b] = [previewCourse(), Course::factory()->create()];
    previewCourse(['title' => 'Empty']);
    $later = previewLesson($a, 5);
    $first = previewLesson($a, 2);
    $tie = previewLesson($a, 2, ['title' => 'Tie']);
    $draftFirst = previewLesson($b, 7);

    (require database_path('migrations/2026_12_28_000300_add_is_preview_to_lessons.php'))->backfill();

    expect(Lesson::where('is_preview', true)->orderBy('id')->pluck('id')->all())->toBe([$first->id, $draftFirst->id]);
});

it('lands staff on their dashboard, not a 403, after logging in from the preview', function () {
    $course = previewCourse();
    foreach ([User::factory()->deptAdmin($course->department)->create(), User::factory()->faculty($course->department)->create(), User::factory()->superAdmin()->create()] as $staff) {
        $this->get(route('student.courses.show', $course))->assertRedirect(route('login'));
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
        auth()->logout();
    }
    // Staff keep an intended page of their own area.
    $admin = User::factory()->deptAdmin($course->department)->create();
    $this->get(route('admin.courses.edit', $course))->assertRedirect(route('login'));
    $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('admin.courses.edit', $course));
});

it('starts the player on a preview video that is not marked unavailable', function () {
    $course = previewCourse();
    previewLesson($course, 1, ['is_preview' => true, 'youtube_video_id' => 'brokenVid01', 'video_status' => 'unavailable']);
    previewLesson($course, 2, ['is_preview' => true, 'youtube_video_id' => 'workingVid2']);

    $this->get(route('courses.preview', $course))->assertSee('youtube-nocookie.com/embed/workingVid2', false)
        ->assertDontSee('youtube-nocookie.com/embed/brokenVid01', false);

    // With nothing else to offer, the flagged one is still shown.
    $only = previewCourse(['title' => 'Only broken']);
    previewLesson($only, 1, ['is_preview' => true, 'youtube_video_id' => 'brokenVid03', 'video_status' => 'unavailable']);
    $this->get(route('courses.preview', $only))->assertSee('youtube-nocookie.com/embed/brokenVid03', false);
});

it('tells signed-in staff nothing they cannot act on', function () {
    $course = previewCourse();
    previewLesson($course, 1);

    $this->actingAs(User::factory()->faculty(Department::factory()->create())->create())
        ->get(route('courses.preview', $course))->assertOk()
        ->assertSee(['No free preview for this course yet', 'Locked'])
        ->assertDontSee('Open the course')->assertDontSee('In the course')->assertDontSee('Log in to');
});
