<?php

use App\Support\YouTubeUrl;

it('extracts the video id from supported links', function (string $url) {
    expect(YouTubeUrl::parseId($url))->toBe('dQw4w9WgXcQ');
})->with([
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://youtube.com/watch?v=dQw4w9WgXcQ&list=PL123&t=42',
    'http://m.youtube.com/watch?feature=share&v=dQw4w9WgXcQ',
    'https://youtu.be/dQw4w9WgXcQ?t=30',
    'https://www.youtube.com/shorts/dQw4w9WgXcQ',
    'https://www.youtube.com/embed/dQw4w9WgXcQ',
    '  https://youtu.be/dQw4w9WgXcQ  ',
]);

it('rejects non-youtube or malformed links', function (string $url) {
    expect(YouTubeUrl::parseId($url))->toBeNull();
})->with(['https://vimeo.com/123', 'https://youtube.com/watch?v=short', 'not a url', 'https://evil.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/playlist?list=PL123']);
