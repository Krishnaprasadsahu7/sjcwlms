<?php

use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Settings;
use App\Support\SettingsStore;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The prohibit flag is static: start each test with it off (so only AppServiceProvider::boot() can turn it on)
// and switch it off again afterwards so later tests can refresh the database.
beforeEach(function () {
    DB::prohibitDestructiveCommands(false);
});

afterEach(function () {
    DB::prohibitDestructiveCommands(false);
});

it('refuses to seed in production', function () {
    $users = User::count();
    $departments = Department::count();
    app()->detectEnvironment(fn () => 'production');

    // The seeder throws before any write; outside tests the console turns that into a non-zero exit code.
    expect(fn () => $this->artisan('db:seed', ['--force' => true])->run())
        ->toThrow(RuntimeException::class, 'Sample data is for development only. Refusing to seed a production database.');

    expect(User::count())->toBe($users)
        ->and(Department::count())->toBe($departments)
        ->and(Setting::count())->toBe(0)
        ->and(User::where('email', 'admin@college.test')->exists())->toBeFalse();
});

it('prohibits migrate:fresh and db:wipe in production', function (string $command) {
    app()->detectEnvironment(fn () => 'production');
    (new AppServiceProvider(app()))->boot(); // the real guard, booted as production

    $this->artisan($command, ['--force' => true])->assertFailed();

    expect(Schema::hasTable('users'))->toBeTrue();
})->with(['migrate:fresh', 'migrate:reset', 'migrate:refresh', 'db:wipe']);

it('still allows plain migrate in production', function () {
    app()->detectEnvironment(fn () => 'production');
    (new AppServiceProvider(app()))->boot();

    $this->artisan('migrate:fresh', ['--force' => true])->assertFailed();
    $this->artisan('migrate', ['--force' => true, '--pretend' => true])->assertSuccessful();

    expect(Schema::hasTable('users'))->toBeTrue();
});

it('refuses only the production environment', function () {
    expect(DatabaseSeeder::refuses('production'))->toBeTrue()
        ->and(DatabaseSeeder::refuses('local'))->toBeFalse()
        ->and(DatabaseSeeder::refuses('testing'))->toBeFalse()
        ->and(DatabaseSeeder::refuses('staging'))->toBeFalse();
});

it('has safe defaults on a clean install', function () {
    expect(Setting::count())->toBe(0)
        ->and(Settings::get('college_name'))->toBe('College LMS')
        ->and(Settings::get('signup_enabled'))->toBeFalse()
        ->and(Settings::get('allowed_email_domains'))->toBe([])
        ->and(Settings::get('weekly_summary_enabled'))->toBeFalse()
        ->and(Settings::get('bulk_upload_enabled'))->toBeTrue()
        ->and(SettingsStore::DEFAULTS['signup_enabled'])->toBeFalse();

    $this->get('/')->assertOk()->assertSee('College LMS');
    $this->get('/login')->assertOk();
    $this->get('/register')->assertStatus(404);
});
