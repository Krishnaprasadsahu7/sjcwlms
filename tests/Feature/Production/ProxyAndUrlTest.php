<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

/** Applies a TRUSTED_PROXIES value the way boot() does, and adds a route that echoes the client IP. */
function trustProxies(array|string|null $proxies): void
{
    config(['lms.trusted_proxies' => $proxies]);
    AppServiceProvider::configureProxies();
    Route::get('/_test/client-ip', fn () => request()->ip());
}

afterEach(fn () => TrustProxies::flushState());

it('ignores X-Forwarded-For when no proxy is trusted', function () {
    trustProxies(null);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/client-ip')
        ->assertOk()->assertSeeText('10.0.0.5');
});

it('believes X-Forwarded-For only from a trusted proxy', function () {
    trustProxies(['10.0.0.5']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/client-ip')->assertSeeText('203.0.113.9');

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.6'])
        ->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/client-ip')->assertSeeText('10.0.0.6');

    trustProxies('*');

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])
        ->withHeader('X-Forwarded-For', '203.0.113.9')
        ->get('/_test/client-ip')->assertSeeText('203.0.113.9');
});

it('reads the trusted proxy list from TRUSTED_PROXIES', function (?string $raw, array|string|null $expected) {
    $parse = function (?string $value) {
        $restore = [getenv('TRUSTED_PROXIES'), $_ENV['TRUSTED_PROXIES'] ?? null, $_SERVER['TRUSTED_PROXIES'] ?? null];
        if ($value === null) {
            putenv('TRUSTED_PROXIES');
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
        } else {
            putenv('TRUSTED_PROXIES='.$value);
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $value;
        }
        try {
            return (require base_path('config/lms.php'))['trusted_proxies'];
        } finally {
            $restore[0] === false ? putenv('TRUSTED_PROXIES') : putenv('TRUSTED_PROXIES='.$restore[0]);
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
            if ($restore[1] !== null) {
                $_ENV['TRUSTED_PROXIES'] = $restore[1];
            }
            if ($restore[2] !== null) {
                $_SERVER['TRUSTED_PROXIES'] = $restore[2];
            }
        }
    };

    expect($parse($raw))->toBe($expected);
})->with([
    'unset' => [null, null],
    'blank' => ['', null],
    'only commas' => [' , ,', null],
    'star' => ['*', '*'],
    'list' => [' 10.0.0.5, ,192.168.0.0/16 ', ['10.0.0.5', '192.168.0.0/16']],
]);

it('keys the verify limiter on the real client ip', function () {
    trustProxies(['10.0.0.5']);

    $from = fn (string $client) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeader('X-Forwarded-For', $client)
        ->get('/verify');

    for ($i = 0; $i < 30; $i++) {
        $from('203.0.113.9')->assertOk();
    }
    $from('203.0.113.9')->assertStatus(429)->assertViewIs('verify.throttled');
    $from('203.0.113.10')->assertOk();
});

it('does not let a spoofed X-Forwarded-For dodge the verify limiter', function () {
    trustProxies(null);

    for ($i = 0; $i < 30; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeader('X-Forwarded-For', '203.0.113.'.$i)
            ->get('/verify')->assertOk();
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeader('X-Forwarded-For', '203.0.113.99')
        ->get('/verify')->assertStatus(429);
});

it('generates https urls under APP_URL including a subfolder', function () {
    config(['app.url' => 'https://lms.example.edu/portal/']);
    AppServiceProvider::configureUrls();

    expect(route('verify.index'))->toBe('https://lms.example.edu/portal/verify')
        ->and(url('/'))->toBe('https://lms.example.edu/portal')
        ->and(url('/'))->not->toContain('/public')
        ->and(asset('build/x.css'))->toBe('https://lms.example.edu/portal/build/x.css');
});

it('leaves urls alone for http APP_URL', function () {
    config(['app.url' => 'http://lms.example.edu/portal']);
    AppServiceProvider::configureUrls();

    expect(route('verify.index'))->toBe('http://localhost/verify');
});

it('marks the session cookie secure for an https APP_URL', function () {
    $load = function (string $appUrl) {
        $keys = ['APP_URL' => $appUrl, 'SESSION_SECURE_COOKIE' => null];
        $saved = [];
        foreach ($keys as $key => $value) {
            $saved[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv($key.'='.$value);
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }
        try {
            return (require base_path('config/session.php'))['secure'];
        } finally {
            foreach ($saved as $key => [$env, $envArr, $server]) {
                $env === false ? putenv($key) : putenv($key.'='.$env);
                unset($_ENV[$key], $_SERVER[$key]);
                if ($envArr !== null) {
                    $_ENV[$key] = $envArr;
                }
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
            }
        }
    };

    expect($load('https://x'))->toBeTrue()
        ->and($load('http://localhost'))->toBeFalse()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');
});
