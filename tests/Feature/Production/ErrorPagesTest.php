<?php

use App\Http\Middleware\SecurityHeaders;
use App\Models\AppearanceVersion;
use App\Models\User;
use App\Support\Appearance\AppearanceDefaults;
use App\Support\Appearance\AppearanceStore;
use App\Support\SettingsStore;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\MaintenanceModeManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['app.debug' => false]);
});

/** Publishes the defaults with $changes merged in, and forgets the per-request caches. */
function publishErrorLook(array $changes): void
{
    AppearanceVersion::create(['data' => array_replace_recursive(AppearanceDefaults::defaults(), $changes)]);
    app()->forgetInstance(AppearanceStore::class);
    app()->forgetInstance(SettingsStore::class);
}

it('renders branded 403, 404, 419 and 429 pages', function () {
    publishErrorLook(['identity' => ['college_name' => "St Joseph's College"]]);

    // 404
    $html = $this->get('/no-such-page')->assertNotFound()->getContent();
    expect($html)->toContain('We couldn&#039;t find that page.')
        ->toContain('St Joseph&#039;s College')
        ->toContain('theme.css')
        ->toContain('<meta name="robots" content="noindex">')
        ->toContain('404');

    // 403
    $student = User::factory()->student()->create();
    $this->actingAs($student)->get('/admin')->assertForbidden()
        ->assertSee("You don't have access to this page.");
    auth()->logout();

    // 419: CSRF checking is on again (Laravel skips it while running unit tests).
    $this->app->instance(ValidateCsrfToken::class, new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $response = $this->post('/logout', ['_token' => 'not-the-token']);
    $response->assertStatus(419)
        ->assertSee('This page expired. Go back, refresh the page and try again.')
        ->assertSee('Sign in again')
        ->assertSee('href="'.url('/login').'"', false);

    // 429
    Route::middleware(['web', 'throttle:1,1'])->get('/_t429', fn () => 'ok');
    $this->get('/_t429')->assertOk();
    $this->get('/_t429')->assertStatus(429)
        ->assertSee('Too many requests. Wait a minute and try again.');
});

it('shows the dashboard button to signed-in users only', function () {
    $this->get('/no-such-page')->assertNotFound()
        ->assertSee('Go to the home page')
        ->assertDontSee('Go to your dashboard');

    $student = User::factory()->student()->create();
    $this->actingAs($student)->get('/no-such-page')->assertNotFound()
        ->assertSee('Go to your dashboard')
        ->assertSee('href="'.route('dashboard').'"', false);
});

it('renders a 404 for routes without the session middleware', function () {
    $this->get('/branding/00000000-0000-0000-0000-000000000000.png')
        ->assertNotFound()
        ->assertSee("We couldn't find that page.")
        ->assertDontSee('Session store not set');
});

it('renders the 500 page with the database down', function () {
    Route::middleware('web')->get('/_t500', fn () => throw new RuntimeException('secret-boom-detail'));

    $connection = DB::connection('mysql');
    $database = config('database.connections.mysql.database');
    $pdo = $connection->getRawPdo();
    $readPdo = $connection->getRawReadPdo();
    try {
        config(['database.connections.mysql.database' => 'lms_missing_db']);
        // Drop the live handles so the next query reconnects with the missing database.
        $connection->setPdo(null)->setReadPdo(null);
        expect(fn () => DB::select('select 1'))->toThrow(QueryException::class);

        $html = $this->get('/_t500')->assertStatus(500)->getContent();
        // The branded pages fall back to the defaults too.
        $this->get('/no-such-page')->assertNotFound()->assertSee("We couldn't find that page.");
    } finally {
        config(['database.connections.mysql.database' => $database]);
        $connection->setPdo($pdo)->setReadPdo($readPdo);
    }

    expect($html)->toContain('Something went wrong on our side')
        ->not->toContain('Whoops')
        ->not->toContain('secret-boom-detail')
        ->not->toContain('RuntimeException')
        ->not->toContain('lms_missing_db');
});

it('renders 500 and 503 without touching the database or vite', function () {
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    (new RegisterErrorViewPaths)();
    $page500 = view('errors::500')->render();
    $page503 = view('errors::503', ['exception' => new HttpException(503, '', null, ['Retry-After' => 60])])->render();

    expect($queries)->toBe(0);
    expect($page500)->toContain('Something went wrong on our side. Please try again in a few minutes.')
        ->toContain(e(config('app.name')))
        ->not->toContain('/build/assets/');
    expect($page503)->toContain('We&#039;re updating the portal. Please try again in a few minutes.')
        ->not->toContain('/build/assets/');
});

/** Maintenance mode kept in the array cache, so no test ever writes storage/framework/down in the checkout. */
function inMemoryMaintenanceMode(): void
{
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->forgetInstance(MaintenanceModeManager::class);
    app()->forgetInstance(MaintenanceMode::class);
}

it('shows the 503 page in maintenance mode, with the security headers', function () {
    inMemoryMaintenanceMode();
    $down = storage_path('framework/down');
    $wasDown = is_file($down);

    $this->app->maintenanceMode()->activate(['retry' => 60, 'status' => 503]);
    try {
        expect(is_file($down))->toBe($wasDown);
        $response = $this->get('/')->assertStatus(503)
            ->assertHeader('Retry-After', '60')
            ->assertSee("We're updating the portal. Please try again in a few minutes.");
        foreach (SecurityHeaders::HEADERS as $name => $value) {
            $response->assertHeader($name, $value);
        }
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
    $this->get('/')->assertOk();
});

it('renders the pre-rendered 503 page (php artisan down --render) without an exception', function () {
    (new RegisterErrorViewPaths)();
    $html = view('errors::503', ['retryAfter' => 120])->render();

    expect($html)->toContain('We&#039;re updating the portal.')
        ->toContain('2 minutes')
        ->not->toContain('/build/assets/');
});

it('falls back to defaults when appearance lookup throws', function () {
    $this->app->instance(AppearanceStore::class, new class extends AppearanceStore
    {
        public function live(): array
        {
            throw new RuntimeException('appearance-broken');
        }
    });

    $this->get('/no-such-page')->assertNotFound()
        ->assertSee("We couldn't find that page.")
        ->assertSee(config('app.name'))
        ->assertDontSee('appearance-broken')
        ->assertDontSee('theme.css');
});

it('sends security headers on error pages', function () {
    $this->get('/no-such-page')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
})->skip(! class_exists('App\Http\Middleware\SecurityHeaders'), 'Security headers (Task 1) are not merged yet.');
