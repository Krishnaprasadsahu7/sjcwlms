<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

const BASE_SECURITY_HEADERS = [
    'X-Content-Type-Options' => 'nosniff',
    'X-Frame-Options' => 'SAMEORIGIN',
    'Referrer-Policy' => 'strict-origin-when-cross-origin',
    'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
];

function assertSecurityHeaders(TestResponse $response): void
{
    foreach (BASE_SECURITY_HEADERS as $name => $value) {
        $response->assertHeader($name, $value);
        expect($response->headers->all(strtolower($name)))->toHaveCount(1);
    }
}

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('sends the security headers on html pages', function () {
    $response = $this->get('/login')->assertOk();

    assertSecurityHeaders($response);
    $response->assertHeaderMissing('Strict-Transport-Security');
    $response->assertHeaderMissing('Content-Security-Policy');
});

it('sends them on /theme.css, /branding 404s and error pages', function () {
    assertSecurityHeaders($this->get('/theme.css')->assertOk());
    assertSecurityHeaders($this->get('/branding/00000000-0000-0000-0000-000000000000.png')->assertNotFound());
    assertSecurityHeaders($this->get('/no-such-page-here')->assertNotFound());

    Route::get('/_test/boom', fn () => throw new RuntimeException('boom'));
    assertSecurityHeaders($this->get('/_test/boom')->assertStatus(500));
});

it('keeps the preview frame header', function () {
    $admin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($admin)->get(route('admin.appearance.preview', 'login'))->assertOk();

    expect($response->headers->all('x-frame-options'))->toBe(['SAMEORIGIN']);
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('never overwrites a header the response already set', function () {
    Route::get('/_test/own-headers', fn () => response('x')
        ->header('X-Frame-Options', 'DENY')
        ->header('Referrer-Policy', 'no-referrer'));

    $response = $this->get('/_test/own-headers');

    expect($response->headers->all('x-frame-options'))->toBe(['DENY'])
        ->and($response->headers->all('referrer-policy'))->toBe(['no-referrer']);
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('does not restrict what the YouTube player needs', function () {
    $policy = $this->get('/login')->headers->get('Permissions-Policy');
    expect($policy)->toBeString()->toContain('camera=()');

    foreach (['fullscreen', 'autoplay', 'encrypted-media', 'picture-in-picture'] as $feature) {
        expect($policy)->not->toContain($feature);
    }
});

it('adds HSTS only on https in production', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');

    config(['lms.hsts_max_age' => 600]);
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=600');

    app()->detectEnvironment(fn () => 'local');
    $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
});

it('still loads fonts and the theme', function () {
    $response = $this->get('/login')->assertOk();

    expect($response->getContent())->toContain('fonts.bunny.net')->toContain('theme.css');
    $response->assertHeaderMissing('Content-Security-Policy');
});

it('reads HSTS_MAX_AGE, falling back to a year when it is unset or blank', function (?string $raw, int $expected) {
    $restore = [getenv('HSTS_MAX_AGE'), $_ENV['HSTS_MAX_AGE'] ?? null, $_SERVER['HSTS_MAX_AGE'] ?? null];
    if ($raw === null) {
        putenv('HSTS_MAX_AGE');
        unset($_ENV['HSTS_MAX_AGE'], $_SERVER['HSTS_MAX_AGE']);
    } else {
        putenv('HSTS_MAX_AGE='.$raw);
        $_ENV['HSTS_MAX_AGE'] = $_SERVER['HSTS_MAX_AGE'] = $raw;
    }
    try {
        $value = (require base_path('config/lms.php'))['hsts_max_age'];
    } finally {
        $restore[0] === false ? putenv('HSTS_MAX_AGE') : putenv('HSTS_MAX_AGE='.$restore[0]);
        unset($_ENV['HSTS_MAX_AGE'], $_SERVER['HSTS_MAX_AGE']);
        if ($restore[1] !== null) {
            $_ENV['HSTS_MAX_AGE'] = $restore[1];
        }
        if ($restore[2] !== null) {
            $_SERVER['HSTS_MAX_AGE'] = $restore[2];
        }
    }

    expect($value)->toBe($expected);
})->with([
    'unset' => [null, 31536000],
    'blank' => ['', 31536000],
    'spaces' => ['  ', 31536000],
    'set' => ['600', 600],
]);
