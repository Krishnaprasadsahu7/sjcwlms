<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

// No test may reach the network.
pest()->beforeEach(function () {
    Http::preventStrayRequests();

    // lms:doctor and the System health card send HEAD https://www.youtube.com/: answer that one request here.
    // To test another answer, use fakeOutboundHttps().
    Http::fake(fn (Request $request) => $request->method() === 'HEAD' && $request->url() === 'https://www.youtube.com/'
        ? Http::response()
        : null);
})->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** Replaces every HTTP fake (the first matching one wins) with this answer to the outbound HTTPS check. */
function fakeOutboundHttps(mixed $answer): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://www.youtube.com/' => $answer]);
}

/** A PNG of the given size that stays small on disk (palette image, one colour), for pixel-limit tests. */
function largePng(int $width, int $height): string
{
    $img = imagecreate($width, $height);
    imagecolorallocate($img, 200, 200, 200);
    ob_start();
    imagepng($img, null, 9);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes;
}
