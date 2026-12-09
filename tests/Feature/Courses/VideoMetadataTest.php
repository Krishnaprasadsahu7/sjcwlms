<?php

use App\Services\Video\VideoLookupException;
use App\Services\Video\VideoMetadata;
use App\Services\Video\VideoUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

it('returns title and thumbnail from oEmbed', function () {
    Http::fake(['www.youtube.com/oembed*' => Http::response(['title' => 'Intro', 'thumbnail_url' => 'https://i.ytimg.com/vi/x/hq.jpg'])]);
    $info = app(VideoMetadata::class)->lookup('dQw4w9WgXcQ');
    expect($info->title)->toBe('Intro')->and($info->durationSeconds)->toBeNull();
});

it('explains private and missing videos', function (int $status, string $message) {
    Http::fake(['www.youtube.com/oembed*' => Http::response('', $status)]);
    expect(fn () => app(VideoMetadata::class)->lookup('dQw4w9WgXcQ'))->toThrow(VideoUnavailableException::class, $message);
})->with([[401, 'private'], [403, 'private'], [404, 'not found']]);

it('does not call a transient YouTube failure unavailable', function (int $status) {
    Http::fake(['www.youtube.com/oembed*' => Http::response('', $status)]);
    try {
        app(VideoMetadata::class)->lookup('dQw4w9WgXcQ');
        $this->fail('expected an exception');
    } catch (VideoLookupException $e) {
        expect($e)->not->toBeInstanceOf(VideoUnavailableException::class)->and($e->getMessage())->toContain('try again');
    }
})->with([429, 500, 503]);

it('reports when YouTube cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('down'));
    expect(fn () => app(VideoMetadata::class)->lookup('dQw4w9WgXcQ'))->toThrow(VideoLookupException::class, 'try again');
});

it('reads duration from the Data API when a key is set', function () {
    config(['services.youtube.key' => 'k']);
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'T', 'thumbnail_url' => 'u']),
        'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [['contentDetails' => ['duration' => 'PT1H2M3S']]]]),
    ]);
    expect(app(VideoMetadata::class)->lookup('dQw4w9WgXcQ')->durationSeconds)->toBe(3723);
});
