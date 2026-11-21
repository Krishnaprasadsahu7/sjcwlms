<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Video T', 'thumbnail_url' => 'https://i.ytimg.com/t.jpg'])]);
    $this->course = Course::factory()->create();
    $this->admin = User::factory()->deptAdmin($this->course->department)->create();
});

it('adds a video lesson with title, thumbnail and duration', function () {
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), [
        'title' => 'Intro', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ?t=5', 'video_duration_seconds' => 212,
    ])->assertRedirect(route('admin.courses.edit', $this->course));
    expect($this->course->lessons()->first())
        ->youtube_video_id->toBe('dQw4w9WgXcQ')->video_title->toBe('Video T')->video_duration_seconds->toBe(212)->position->toBe(1);
});

it('accepts a scheme-less link', function () {
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), [
        'title' => 'Intro', 'youtube_url' => 'youtu.be/dQw4w9WgXcQ', 'video_duration_seconds' => 50,
    ])->assertSessionHasNoErrors();
    expect($this->course->lessons()->first()->youtube_video_id)->toBe('dQw4w9WgXcQ');
});

it('rejects bad links, private videos and missing duration', function () {
    $post = fn (array $d) => $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), ['title' => 'L'] + $d);
    $post(['youtube_url' => 'https://vimeo.com/1', 'video_duration_seconds' => 10])->assertSessionHasErrors('youtube_url');
    $post(['youtube_url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertSessionHasErrors('video_duration_seconds');
    Http::swap(new Factory); // first matching stub wins, so start fresh
    Http::fake(['www.youtube.com/oembed*' => Http::response('', 401)]);
    $post(['youtube_url' => 'https://youtu.be/aaaaaaaaaaa', 'video_duration_seconds' => 10])->assertSessionHasErrors('youtube_url');
    expect(session('errors')->first('youtube_url'))->toContain('private');
});

it('stores notes and a private pdf, and deletes the pdf with the lesson', function () {
    Storage::fake('local');
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), [
        'title' => 'Reading', 'notes_text' => '# Heading', 'notes_pdf' => UploadedFile::fake()->create('n.pdf', 100, 'application/pdf'),
    ])->assertRedirect();
    $lesson = $this->course->lessons()->first();
    Storage::disk('local')->assertExists($lesson->notes_pdf_path);
    $this->actingAs($this->admin)->delete(route('admin.lessons.destroy', $lesson))->assertRedirect();
    Storage::disk('local')->assertMissing($lesson->notes_pdf_path);
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), ['title' => 'X', 'notes_pdf' => UploadedFile::fake()->create('a.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('notes_pdf');
});

it('reorders lessons and rejects foreign ids', function () {
    [$a, $b] = Lesson::factory()->for($this->course)->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $foreign = Lesson::factory()->create();
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.reorder', $this->course), ['lesson_ids' => [$b->id, $foreign->id]])->assertStatus(422);
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.reorder', $this->course), ['lesson_ids' => [$b->id, $a->id]])->assertRedirect();
    expect($this->course->lessons()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('resets unfinished progress when the video changes', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create();
    $done = LessonProgress::factory()->for($lesson)->create(['watched_seconds' => 290, 'percent_watched' => 96, 'completed_at' => now()]);
    $partial = LessonProgress::factory()->for($lesson)->create(['watched_seconds' => 60, 'percent_watched' => 20, 'watched_intervals' => [[0, 60]]]);
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'New', 'youtube_url' => 'https://youtu.be/bbbbbbbbbbb', 'video_duration_seconds' => 100]);
    expect($partial->fresh()->watched_seconds)->toBe(0)->and($done->fresh()->completed_at)->not->toBeNull();
});

it('forbids lesson changes on another department course', function () {
    $foreign = Lesson::factory()->create();
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $foreign), ['title' => 'X'])->assertForbidden();
    $this->actingAs($this->admin)->delete(route('admin.lessons.destroy', $foreign))->assertForbidden();
});

it('renders the lesson editor and the managed lesson list', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create(['position' => 1]);
    Lesson::factory()->for($this->course)->textOnly()->create(['position' => 2]);
    $this->actingAs($this->admin)->get(route('admin.courses.lessons.create', $this->course))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.lessons.edit', $lesson))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))
        ->assertOk()->assertSee(route('admin.lessons.edit', $lesson), false)->assertSee('Add lesson');
});
