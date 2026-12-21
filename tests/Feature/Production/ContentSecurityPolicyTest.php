<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

function cspNonceOf(string $header): ?string
{
    return preg_match("/'nonce-([^']+)'/", $header, $m) === 1 ? $m[1] : null;
}

it('sends an enforcing CSP with a fresh nonce on HTML pages', function () {
    $first = $this->get('/login')->assertOk();
    $header = $first->headers->get('Content-Security-Policy');

    expect($header)->toBeString()->toContain("'nonce-");
    foreach ([
        "default-src 'self'",
        "script-src 'self' 'nonce-",
        "'unsafe-eval' https://www.youtube.com https://s.ytimg.com",
        "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
        "font-src 'self' data: https://fonts.bunny.net",
        "img-src 'self' data: blob: https://i.ytimg.com",
        "frame-src 'self' blob: https://www.youtube.com https://www.youtube-nocookie.com",
        "connect-src 'self'",
        "media-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ] as $directive) {
        expect($header)->toContain($directive);
    }

    $nonce = cspNonceOf($header);
    expect(strlen(base64_decode($nonce, true)))->toBe(16);
    preg_match_all('/<script[^>]*\ssrc=[^>]*>/', $first->getContent(), $tags);
    expect($tags[0])->not->toBeEmpty();
    foreach ($tags[0] as $tag) {
        expect($tag)->toContain('nonce="'.$nonce.'"');
    }

    $second = $this->get('/login')->headers->get('Content-Security-Policy');
    expect(cspNonceOf($second))->not->toBe($nonce);
});

it('sends Report-Only when CSP_MODE=report and nothing when off', function () {
    config(['lms.csp' => 'report']);
    $report = $this->get('/login')->assertOk();
    $report->assertHeaderMissing('Content-Security-Policy');
    expect($report->headers->get('Content-Security-Policy-Report-Only'))->toContain("default-src 'self'");

    config(['lms.csp' => 'off']);
    $off = $this->get('/login')->assertOk();
    $off->assertHeaderMissing('Content-Security-Policy');
    $off->assertHeaderMissing('Content-Security-Policy-Report-Only');
});

it('does not send CSP on PDF downloads, theme.css and media', function () {
    Storage::fake('public');
    Storage::disk('public')->put('departments/'.str_repeat('a', 40).'.png', 'png');
    Route::get('/_test/pdf', fn () => response('%PDF-1.4', 200, ['Content-Type' => 'application/pdf']));
    Route::get('/_test/download', fn () => response()->streamDownload(fn () => print ('x'), 'a.txt'));
    Route::get('/_test/file', fn () => response()->file(base_path('composer.json')));

    foreach (['/_test/pdf', '/_test/download', '/_test/file', '/theme.css', '/media/departments/'.str_repeat('a', 40).'.png'] as $url) {
        $r = $this->get($url);
        expect($r->headers->has('Content-Security-Policy'))->toBeFalse($url.' '.$r->headers->get('Content-Type'));
    }
});

it('puts the nonce on every inline script', function () {
    $admin = User::factory()->superAdmin()->create();

    $response = $this->actingAs($admin)->get(route('admin.appearance.preview', 'login'))->assertOk();
    $nonce = cspNonceOf($response->headers->get('Content-Security-Policy'));
    preg_match_all('/<script\b[^>]*>/', $response->getContent(), $tags);

    $inline = array_filter($tags[0], fn (string $tag) => ! str_contains($tag, ' src='));
    expect($inline)->not->toBeEmpty();
    foreach ($inline as $tag) {
        expect($tag)->toContain('nonce="'.$nonce.'"');
    }
});

it('keeps the policy when the response set its own', function () {
    Route::get('/_test/own-csp', fn () => response('<p>x</p>', 200, ['Content-Type' => 'text/html', 'Content-Security-Policy' => "default-src 'none'"]));

    $response = $this->get('/_test/own-csp');
    expect($response->headers->all('content-security-policy'))->toBe(["default-src 'none'"]);

    $admin = User::factory()->superAdmin()->create();
    $preview = $this->actingAs($admin)->get(route('admin.appearance.preview', 'login'))->assertOk();
    expect($preview->headers->all('x-frame-options'))->toBe(['SAMEORIGIN']);
});

it('renders the static error pages with the policy and no nonce needed', function () {
    config(['app.debug' => false]);
    Route::get('/_test/boom-csp', fn () => throw new RuntimeException('boom'));

    $this->get('/_test/boom-csp')->assertStatus(500)->assertHeader('Content-Security-Policy');
});

it('leaves the framework debug error page without a CSP only when APP_DEBUG is on', function () {
    Route::get('/_test/boom', fn () => throw new RuntimeException('boom'));

    config(['app.debug' => true]);
    $debug = $this->get('/_test/boom');
    $debug->assertStatus(500);
    expect($debug->headers->has('Content-Security-Policy'))->toBeFalse();

    config(['app.debug' => false]);
    $prod = $this->get('/_test/boom');
    $prod->assertStatus(500);
    expect($prod->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-");
});
