<?php

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->course = Course::factory()->create();
    $this->admin = User::factory()->deptAdmin($this->course->department)->create();
    $this->fakeOembed = function ($response) {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['www.youtube.com/oembed*' => $response]);
    };
});

it('saves other edits on a flagged lesson when YouTube says the video is still unavailable', function () {
    ($this->fakeOembed)(Http::response('', 404));
    $lesson = Lesson::factory()->for($this->course)->video(300)->create(['video_status' => 'unavailable']);
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'New title', 'youtube_url' => 'https://youtu.be/'.$lesson->youtube_video_id])
        ->assertRedirect(route('admin.courses.edit', $this->course))->assertSessionHasNoErrors()
        ->assertSessionHas('warning', 'The video is still unavailable on YouTube.');
    expect($lesson->fresh())->title->toBe('New title')->video_status->toBe('unavailable')->video_duration_seconds->toBe(300);
});

it('saves other edits on a flagged lesson when YouTube cannot be reached', function () {
    ($this->fakeOembed)(Http::response('', 503));
    $lesson = Lesson::factory()->for($this->course)->video(300)->create(['video_status' => 'unavailable']);
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'New title', 'youtube_url' => 'https://youtu.be/'.$lesson->youtube_video_id])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('warning', "Couldn't reach YouTube to re-check the video; it stays flagged.");
    expect($lesson->fresh())->title->toBe('New title')->video_status->toBe('unavailable');
});

it('still blocks a changed link that fails the lookup', function () {
    ($this->fakeOembed)(Http::response('', 404));
    $lesson = Lesson::factory()->for($this->course)->video(300)->create(['video_status' => 'unavailable']);
    $this->actingAs($this->admin)->put(route('admin.lessons.update', $lesson), ['title' => 'New title', 'youtube_url' => 'https://youtu.be/bbbbbbbbbbb', 'video_duration_seconds' => 100])
        ->assertSessionHasErrors('youtube_url');
    expect($lesson->fresh()->title)->not->toBe('New title');
});
