<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * `php artisan optimize` must succeed and the app must still serve its pages from the caches.
 * The caches go to a scratch folder (paths relative to the app, which Laravel accepts on every
 * OS); the real bootstrap/cache is never written.
 */

beforeEach(function () {
    $this->cacheDir = 'storage/framework/testing/optimize-'.Str::lower(Str::random(10));
    File::ensureDirectoryExists(base_path($this->cacheDir.'/views'));

    $connection = config('database.default');
    $this->env = [
        ...getenv(),
        'APP_CONFIG_CACHE' => $this->cacheDir.'/config.php',
        'APP_ROUTES_CACHE' => $this->cacheDir.'/routes.php',
        'APP_EVENTS_CACHE' => $this->cacheDir.'/events.php',
        'APP_SERVICES_CACHE' => $this->cacheDir.'/services.php',
        'APP_PACKAGES_CACHE' => $this->cacheDir.'/packages.php',
        // Compiled views go to the scratch folder too, never the real storage/framework/views.
        'VIEW_COMPILED_PATH' => base_path($this->cacheDir.'/views'),
        // The same database this test process uses (a parallel run renames it at runtime; host and port
        // may come from the runtime config rather than the environment).
        'DB_HOST' => (string) config("database.connections.$connection.host"),
        'DB_PORT' => (string) config("database.connections.$connection.port"),
        'DB_DATABASE' => config("database.connections.$connection.database"),
    ];
});

afterEach(function () {
    File::deleteDirectory(base_path($this->cacheDir));

    expect(file_exists(base_path('bootstrap/cache/config.php')))->toBeFalse('bootstrap/cache/config.php exists: something cached into the real folder')
        ->and(file_exists(base_path('bootstrap/cache/routes-v7.php')))->toBeFalse('bootstrap/cache/routes-v7.php exists: something cached into the real folder')
        ->and(file_exists(base_path('bootstrap/cache/events.php')))->toBeFalse('bootstrap/cache/events.php exists: something cached into the real folder');
});

it('caches config, routes, events and views and serves pages from the caches', function () {
    $run = fn (array $command) => Process::env($this->env)->path(base_path())->timeout(180)->run($command);

    $optimize = $run([PHP_BINARY, 'artisan', 'optimize']);
    expect($optimize->exitCode())->toBe(0, $optimize->output().$optimize->errorOutput());
    foreach (['config', 'routes', 'events', 'services', 'packages'] as $name) {
        expect(file_exists(base_path("{$this->cacheDir}/{$name}.php")))->toBeTrue("{$name}.php was not cached");
    }
    expect(glob(base_path($this->cacheDir.'/views/*.php')))->not->toBeEmpty('views were not compiled into the scratch folder');

    $list = $run([PHP_BINARY, 'artisan', 'route:list', '--json']);
    expect($list->exitCode())->toBe(0, $list->errorOutput());
    $names = array_column(json_decode($list->output(), true), 'name');
    expect($names)->toContain('verify.index', 'theme.css', 'media.show', 'dashboard', 'home');

    foreach (['/login' => '200', '/verify' => '200', '/theme.css' => '200', '/' => '200', '/dashboard' => '302', '/no-such-page' => '404'] as $path => $status) {
        $served = $run([PHP_BINARY, 'tests/fixtures/serve-from-cache.php', $path]);
        expect(trim($served->output()))->toBe($status, "GET {$path} from the caches: ".$served->output().$served->errorOutput());
    }
})->group('slow');
