<?php

use App\Models\AuditLog;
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
    Http::preventStrayRequests(); // the new factory starts without the global network guard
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
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'New', 'youtube_url' => 'https://youtu.be/bbbbbbbbbbb', 'video_duration_seconds' => 100])
        ->assertRedirect(route('admin.courses.edit', $this->course))->assertSessionHasNoErrors();
    expect($partial->fresh())->watched_seconds->toBe(0)->percent_watched->toBe(0)->and($partial->fresh()->watched_intervals ?: [])->toBe([])
        ->and($done->fresh())->watched_seconds->toBe(290)->percent_watched->toBe(96)->completed_at->not->toBeNull();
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

it('stores the notes text and increments positions', function () {
    $post = fn (string $t) => $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), ['title' => $t, 'notes_text' => '# Hi '.$t]);
    $post('One');
    $post('Two');
    $lessons = $this->course->lessons()->get();
    expect($lessons->pluck('position')->all())->toBe([1, 2])->and($lessons[1]->notes_text)->toBe('# Hi Two');
});

it('removes a pdf when asked', function () {
    Storage::fake('local');
    $lesson = Lesson::factory()->for($this->course)->textOnly()->create(['notes_pdf_path' => 'lessons/pdfs/old.pdf']);
    Storage::disk('local')->put('lessons/pdfs/old.pdf', 'x');
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'T', 'remove_pdf' => '1'])->assertRedirect();
    Storage::disk('local')->assertMissing('lessons/pdfs/old.pdf');
    expect($lesson->fresh()->notes_pdf_path)->toBeNull();
});

it('deletes the old pdf when a new one replaces it', function () {
    Storage::fake('local');
    $lesson = Lesson::factory()->for($this->course)->textOnly()->create(['notes_pdf_path' => 'lessons/pdfs/old.pdf']);
    Storage::disk('local')->put('lessons/pdfs/old.pdf', 'x');
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), [
        'title' => 'T', 'notes_pdf' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'),
    ])->assertRedirect();
    $path = $lesson->fresh()->notes_pdf_path;
    expect($path)->not->toBe('lessons/pdfs/old.pdf');
    Storage::disk('local')->assertExists($path);
    Storage::disk('local')->assertMissing('lessons/pdfs/old.pdf');
});

it('keeps the old pdf and removes the new upload when the save fails', function () {
    Storage::fake('local');
    $lesson = Lesson::factory()->for($this->course)->textOnly()->create(['notes_pdf_path' => 'lessons/pdfs/old.pdf']);
    Storage::disk('local')->put('lessons/pdfs/old.pdf', 'x');
    Lesson::saving(fn () => throw new RuntimeException('db down'));
    $this->withoutExceptionHandling();
    try {
        $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), [
            'title' => 'T', 'notes_pdf' => UploadedFile::fake()->create('new.pdf', 50, 'application/pdf'),
        ]);
    } catch (RuntimeException) {
    }
    Lesson::flushEventListeners();
    Storage::disk('local')->assertExists('lessons/pdfs/old.pdf');
    expect(Storage::disk('local')->allFiles('lessons/pdfs'))->toBe(['lessons/pdfs/old.pdf']);
});

it('rejects reorder lists with duplicate or missing ids', function () {
    [$a, $b] = Lesson::factory()->for($this->course)->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $url = route('admin.courses.lessons.reorder', $this->course);
    $this->actingAs($this->admin)->post($url, ['lesson_ids' => [$a->id, $a->id]])->assertStatus(422);
    $this->actingAs($this->admin)->post($url, ['lesson_ids' => [$a->id]])->assertStatus(422);
    $this->actingAs($this->admin)->post($url, [])->assertStatus(422);
    expect($this->course->lessons()->pluck('id')->all())->toBe([$a->id, $b->id]);
});

it('lets assigned faculty add lessons but not unassigned faculty', function () {
    $assigned = User::factory()->faculty($this->course->department)->create();
    $other = User::factory()->faculty($this->course->department)->create();
    $this->course->faculty()->attach($assigned->id);
    $url = route('admin.courses.lessons.store', $this->course);
    $this->actingAs($assigned)->post($url, ['title' => 'Ok'])->assertRedirect();
    $this->actingAs($other)->post($url, ['title' => 'No'])->assertForbidden();
    expect($this->course->lessons()->pluck('title')->all())->toBe(['Ok']);
});

it('forbids create, store and reorder on another department course', function () {
    $foreign = Course::factory()->create();
    $this->actingAs($this->admin)->get(route('admin.courses.lessons.create', $foreign))->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $foreign), ['title' => 'X'])->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.courses.lessons.reorder', $foreign), ['lesson_ids' => []])->assertForbidden();
    expect($foreign->lessons()->count())->toBe(0);
});

it('clears the video fields when the link is removed', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create();
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'Text now', 'youtube_url' => ''])->assertRedirect();
    expect($lesson->fresh())->youtube_video_id->toBeNull()->video_title->toBeNull()->video_thumbnail->toBeNull()->video_duration_seconds->toBeNull();
});

it('does not look the video up again when the link is unchanged', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake();
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), [
        'title' => 'Renamed', 'youtube_url' => 'https://youtu.be/'.$lesson->youtube_video_id,
    ])->assertRedirect()->assertSessionHasNoErrors();
    Http::assertNothingSent();
    expect($lesson->fresh())->title->toBe('Renamed')->video_duration_seconds->toBe(300);
});

it('treats a Data API duration outside 1..86400 as absent', function () {
    config(['services.youtube.key' => 'k']);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'T', 'thumbnail_url' => 'https://i.ytimg.com/t.jpg']),
        'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [['contentDetails' => ['duration' => 'P2D']]]]),
    ]);
    $url = route('admin.courses.lessons.store', $this->course);
    $this->actingAs($this->admin)->post($url, ['title' => 'Long', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ'])
        ->assertSessionHasErrors('video_duration_seconds');
    $this->actingAs($this->admin)->post($url, ['title' => 'Long', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'video_duration_seconds' => 120])
        ->assertSessionHasNoErrors();
    expect($this->course->lessons()->first()->video_duration_seconds)->toBe(120);
});

it('clears the unavailable flag when the same link is saved again and the video is fine', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create(['video_status' => 'unavailable', 'video_checked_at' => now()->subDay()]);
    $url = 'https://youtu.be/'.$lesson->youtube_video_id;
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'Same', 'youtube_url' => $url])
        ->assertRedirect(route('admin.courses.edit', $this->course))->assertSessionHasNoErrors();
    $lesson->refresh();
    expect($lesson->video_status)->toBe('ok')->and($lesson->video_checked_at->isToday())->toBeTrue()->and($lesson->video_duration_seconds)->toBe(300);
    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))->assertDontSee('Video unavailable');
});

it('does not look up an unchanged ok video', function () {
    $lesson = Lesson::factory()->for($this->course)->video(300)->create(['video_status' => 'ok']);
    Http::fake(fn () => throw new RuntimeException('no lookup expected'));
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'Same', 'youtube_url' => 'https://youtu.be/'.$lesson->youtube_video_id])
        ->assertSessionHasNoErrors();
});

it('saves the free preview tick on create and update and audits it', function () {
    $store = fn (array $d) => $this->actingAs($this->admin)->post(route('admin.courses.lessons.store', $this->course), $d)->assertSessionHasNoErrors();
    $checked = 'name="is_preview" value="1" class="form-check" checked';
    // Ticked by default only while the course has no lessons.
    $this->actingAs($this->admin)->get(route('admin.courses.lessons.create', $this->course))
        ->assertSee('Free preview')->assertSee($checked, false);

    $store(['title' => 'First']);
    $store(['title' => 'Second', 'is_preview' => '0']);
    $store(['title' => 'Third', 'is_preview' => '1']);
    $store(['title' => 'Fourth']);
    $lessons = $this->course->lessons()->get();
    expect($lessons->pluck('is_preview')->all())->toBe([true, false, true, false]);
    $third = $lessons[2];

    $this->actingAs($this->admin)->get(route('admin.courses.lessons.create', $this->course))->assertDontSee($checked, false);
    $this->actingAs($this->admin)->get(route('admin.lessons.edit', $third))->assertSee($checked, false);

    $update = fn (array $d) => $this->actingAs($this->admin)->put(route('admin.lessons.update', $third), ['title' => 'Third'] + $d)->assertSessionHasNoErrors();
    $details = fn () => AuditLog::where('action', 'lesson.updated')->latest('id')->first()->details;
    $update(['is_preview' => '0']);
    expect($third->fresh()->is_preview)->toBeFalse()->and($details()['is_preview'])->toBeFalse();
    $update(['is_preview' => '1']);
    expect($third->fresh()->is_preview)->toBeTrue()->and($details()['is_preview'])->toBeTrue();
    expect(AuditLog::where('action', 'lesson.created')->first()->details['is_preview'])->toBeTrue();

    $this->actingAs($this->admin)->put(route('admin.lessons.update', $third), ['title' => 'T', 'is_preview' => 'yes please'])->assertSessionHasErrors('is_preview');
});
