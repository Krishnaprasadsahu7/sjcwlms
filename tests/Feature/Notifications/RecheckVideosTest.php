<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\VideosUnavailable;
use App\Services\Video\VideoInfo;
use App\Services\Video\VideoLookupException;
use App\Services\Video\VideoMetadata;
use App\Services\Video\VideoUnavailableException;
use App\Services\Video\YouTubeVideoMetadata;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/** Binds a stub lookup: each id maps to a VideoInfo or a Throwable; unmapped ids are fine. Returns the call log. */
function stubVideos(array $answers): ArrayObject
{
    $calls = new ArrayObject;
    app()->instance(VideoMetadata::class, new class($answers, $calls) implements VideoMetadata
    {
        public function __construct(private array $answers, private ArrayObject $calls) {}

        public function status(string $videoId): VideoInfo
        {
            return $this->lookup($videoId);
        }

        public function lookup(string $videoId): VideoInfo
        {
            $this->calls[] = $videoId;
            $answer = $this->answers[$videoId] ?? new VideoInfo('Title', 'https://i.ytimg.com/x.jpg');
            if ($answer instanceof Throwable) {
                throw $answer;
            }

            return $answer;
        }
    });

    return $calls;
}

beforeEach(function () {
    Notification::fake();
    $this->dept = Department::factory()->create(['name' => 'Pharmacology', 'code' => 'PHAR']);
    $this->admin = User::factory()->deptAdmin($this->dept)->create();
    $this->course = Course::factory()->for($this->dept)->published()->create(['title' => 'Basics']);
});

it('flags a video YouTube reports missing and emails the department admins once', function () {
    $lesson = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'GONEgone001', 'title' => 'Intro']);
    stubVideos(['GONEgone001' => new VideoUnavailableException('Video not found. Check the link.')]);

    $this->artisan('lms:recheck-videos')->assertSuccessful()->expectsOutputToContain('flagged 1');

    $lesson->refresh();
    expect($lesson->video_status)->toBe('unavailable')
        ->and($lesson->video_checked_at)->not->toBeNull();
    Notification::assertSentTo($this->admin, VideosUnavailable::class,
        fn (VideosUnavailable $n) => $n->lessons->pluck('id')->all() === [$lesson->id]);
    $mail = (new VideosUnavailable($this->dept, collect([$lesson])))->toMail($this->admin);
    expect($mail->subject)->toBe('Videos unavailable in Pharmacology')
        ->and(implode("\n", $mail->introLines))->toContain('Basics – Intro')
        ->toContain(route('admin.lessons.edit', $lesson))
        ->toContain('Public or Unlisted');

    $this->artisan('lms:recheck-videos')->assertSuccessful();
    Notification::assertSentTimes(VideosUnavailable::class, 1);
    expect(new VideosUnavailable($this->dept, collect()))->toBeInstanceOf(ShouldQueue::class)
        ->and((new VideosUnavailable($this->dept, collect()))->afterCommit)->toBeTrue();
});

it('leaves the status alone when YouTube cannot be reached', function () {
    $lesson = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'FLAKYflaky1']);
    stubVideos(['FLAKYflaky1' => new VideoLookupException("Couldn't reach YouTube to check the video. Please try again.")]);

    $this->artisan('lms:recheck-videos')->assertSuccessful()->expectsOutputToContain('skipped 1');

    $lesson->refresh();
    expect($lesson->video_status)->toBe('ok')->and($lesson->video_checked_at)->toBeNull();
    Notification::assertNothingSent();
});

it('clears the flag when the video is back, without email', function () {
    $lesson = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'BACKback001', 'video_status' => 'unavailable']);
    stubVideos([]);

    $this->artisan('lms:recheck-videos')->assertSuccessful()->expectsOutputToContain('cleared 1');

    $lesson->refresh();
    expect($lesson->video_status)->toBe('ok')->and($lesson->video_checked_at)->not->toBeNull();
    Notification::assertNothingSent();
});

it('looks each video id up once and sends one email per department', function () {
    $other = Course::factory()->for($this->dept)->create();
    $a = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'SHAREDid001']);
    $b = Lesson::factory()->for($other)->create(['youtube_video_id' => 'SHAREDid001']);
    $anat = Department::factory()->create(['name' => 'Anatomy', 'code' => 'ANAT']);
    $anatAdmin = User::factory()->deptAdmin($anat)->create();
    $c = Lesson::factory()->for(Course::factory()->for($anat))->create(['youtube_video_id' => 'ANATgone001']);
    Lesson::factory()->for($this->course)->textOnly()->create();
    $gone = new VideoUnavailableException('This video is private. Set it to Public or Unlisted on YouTube.');
    $calls = stubVideos(['SHAREDid001' => $gone, 'ANATgone001' => $gone]);

    $this->artisan('lms:recheck-videos')->assertSuccessful()->expectsOutputToContain('checked 2, flagged 3, cleared 0, skipped 0');

    expect(collect($calls)->sort()->values()->all())->toBe(['ANATgone001', 'SHAREDid001']);
    Notification::assertSentToTimes($this->admin, VideosUnavailable::class, 1);
    Notification::assertSentTo($this->admin, VideosUnavailable::class,
        fn (VideosUnavailable $n) => $n->department->is($this->dept) && $n->lessons->pluck('id')->sort()->values()->all() === [$a->id, $b->id]);
    Notification::assertSentToTimes($anatAdmin, VideosUnavailable::class, 1);
    Notification::assertSentTo($anatAdmin, VideosUnavailable::class,
        fn (VideosUnavailable $n) => $n->lessons->pluck('id')->all() === [$c->id]);
});

it('writes nothing and sends nothing when the run dies part-way', function () {
    $gone = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'AAAAgone001']);
    $back = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'BBBBback001', 'video_status' => 'unavailable']);
    Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'CCCCboom001']);
    Exceptions::fake();
    stubVideos([
        'AAAAgone001' => new VideoUnavailableException('Video not found. Check the link.'),
        'CCCCboom001' => new RuntimeException('bug in the lookup'),
    ]);

    $this->artisan('lms:recheck-videos')->assertFailed()->expectsOutputToContain('nothing was changed');

    Exceptions::assertReported(RuntimeException::class);
    expect($gone->fresh()->video_status)->toBe('ok')->and($gone->fresh()->video_checked_at)->toBeNull()
        ->and($back->fresh()->video_status)->toBe('unavailable');
    Notification::assertNothingSent();

    // The next night the lookup works again: the flag and its one email still happen.
    stubVideos(['AAAAgone001' => new VideoUnavailableException('Video not found. Check the link.')]);
    $this->artisan('lms:recheck-videos')->assertSuccessful()->expectsOutputToContain('flagged 1, cleared 1');
    expect($gone->fresh()->video_status)->toBe('unavailable');
    Notification::assertSentToTimes($this->admin, VideosUnavailable::class, 1);
});

it('stops after five unreachable answers in a row and applies only what it learned', function () {
    $first = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'AAAAgone001']);
    $answers = ['AAAAgone001' => new VideoUnavailableException('Video not found. Check the link.')];
    foreach (range(1, 6) as $n) {
        $id = 'BBBBflaky0'.$n;
        Lesson::factory()->for($this->course)->create(['youtube_video_id' => $id, 'video_status' => 'unavailable']);
        $answers[$id] = new VideoLookupException("Couldn't reach YouTube to check the video. Please try again.");
    }
    $last = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'ZZZZgone001']);
    $answers['ZZZZgone001'] = new VideoUnavailableException('Video not found. Check the link.');
    $calls = stubVideos($answers);

    $this->artisan('lms:recheck-videos')->assertSuccessful()
        ->expectsOutputToContain('YouTube unreachable, stopping after 6 checks')
        ->expectsOutputToContain('checked 1, flagged 1, cleared 0, skipped 5');

    expect(count($calls))->toBe(6)
        ->and($first->fresh()->video_status)->toBe('unavailable')
        ->and($last->fresh()->video_status)->toBe('ok')->and($last->fresh()->video_checked_at)->toBeNull()
        ->and(Lesson::where('youtube_video_id', 'like', 'BBBB%')->where('video_status', 'unavailable')->count())->toBe(6);
    Notification::assertSentTo($this->admin, VideosUnavailable::class, fn ($n) => $n->lessons->pluck('id')->all() === [$first->id]);
});

it('does not touch updated_at when it records a check', function () {
    $lesson = Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'GONEgone001']);
    $lesson->forceFill(['updated_at' => now()->subWeek()->startOfSecond()])->saveQuietly();
    $before = $lesson->fresh()->updated_at;
    stubVideos(['GONEgone001' => new VideoUnavailableException('Video not found. Check the link.')]);

    $this->artisan('lms:recheck-videos')->assertSuccessful();

    expect($lesson->fresh()->updated_at->equalTo($before))->toBeTrue()
        ->and($lesson->fresh()->video_checked_at)->not->toBeNull();
});

it('does not count a blank video id as unavailable', function () {
    Lesson::factory()->for($this->course)->create(['youtube_video_id' => '', 'video_status' => 'unavailable']);
    $flagged = Lesson::factory()->for($this->course)->create(['video_status' => 'unavailable']);
    expect(Lesson::videoUnavailable()->pluck('id')->all())->toBe([$flagged->id]);
});

it('emails super admins when the department has no admin', function () {
    $lonely = Department::factory()->create();
    User::factory()->deptAdmin($lonely)->disabled()->create();
    $super = User::factory()->superAdmin()->create();
    $inactiveSuper = User::factory()->superAdmin()->disabled()->create();
    Lesson::factory()->for(Course::factory()->for($lonely))->create(['youtube_video_id' => 'LONELYgone1']);
    stubVideos(['LONELYgone1' => new VideoUnavailableException('Video not found. Check the link.')]);

    $this->artisan('lms:recheck-videos')->assertSuccessful();

    Notification::assertSentTo($super, VideosUnavailable::class);
    Notification::assertNotSentTo($inactiveSuper, VideosUnavailable::class);
    Notification::assertNotSentTo($this->admin, VideosUnavailable::class);
});

it('shows the flag to staff and a notice to students', function () {
    $lesson = Lesson::factory()->for($this->course)->create(['video_status' => 'unavailable', 'position' => 1]);
    $fine = Lesson::factory()->for($this->course)->create(['position' => 2]);

    $this->actingAs($this->admin)->get(route('admin.courses.edit', $this->course))
        ->assertOk()->assertSeeTextInOrder([$lesson->title, 'Video unavailable', $fine->title]);

    $student = User::factory()->student()->create();
    $enrollment = Enrollment::factory()->for($student)->for($this->course)->create();
    $notice = 'This video is currently unavailable on YouTube. Your department has been told.';
    $this->actingAs($student)->get(route('student.lessons.show', $lesson))->assertOk()->assertSee($notice);
    // Strict lesson order: the lesson before it is finished first.
    $enrollment->progress()->where('lesson_id', $lesson->id)->update(['completed_at' => now()]);
    $this->actingAs($student)->get(route('student.lessons.show', $fine))->assertOk()->assertDontSee($notice);
});

it('re-checks status without the duration call', function () {
    config(['services.youtube.key' => 'k']);
    app()->forgetInstance(VideoMetadata::class);
    app()->bind(VideoMetadata::class, YouTubeVideoMetadata::class);
    Lesson::factory()->for($this->course)->create(['youtube_video_id' => 'dQw4w9WgXcQ']);
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'T', 'thumbnail_url' => 'https://i.ytimg.com/t.jpg']),
        'www.googleapis.com/*' => Http::response(['items' => [['contentDetails' => ['duration' => 'PT1M']]]]),
    ]);

    $this->artisan('lms:recheck-videos')->assertSuccessful();

    Http::assertSent(fn ($r) => str_contains($r->url(), 'youtube.com/oembed'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'googleapis.com'));
});
