<?php

use App\Models\Department;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;

it('records an audit entry with actor, subject and details', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    $d = Department::factory()->create();
    $log = Audit::log('department.created', $d, ['name' => $d->name]);
    expect($log->user_id)->toBe($admin->id)
        ->and($log->subject_type)->toBe(Department::class)
        ->and($log->subject_id)->toBe($d->id)
        ->and($log->details)->toBe(['name' => $d->name]);
});

it('records an audit entry without actor or subject', function () {
    $log = Audit::log('settings.updated');
    expect($log->user_id)->toBeNull()
        ->and($log->subject_type)->toBeNull()
        ->and($log->fresh()->action)->toBe('settings.updated');
});

it('gets defaults and round-trips values', function () {
    expect(Settings::get('signup_enabled', false))->toBeFalse();
    Settings::set('allowed_email_domains', ['college.edu']);
    expect(Settings::get('allowed_email_domains'))->toBe(['college.edu']);
});

it('falls back to built-in defaults when no default is passed', function () {
    expect(Settings::get('bulk_upload_enabled'))->toBeTrue()
        ->and(Settings::get('college_name'))->toBe('College LMS')
        ->and(Settings::get('signup_enabled'))->toBeFalse()
        ->and(Settings::get('allowed_email_domains'))->toBe([])
        ->and(Settings::get('unknown_key'))->toBeNull()
        ->and(Settings::get('unknown_key', 'x'))->toBe('x');
});

it('prefers stored values over defaults and clears cache on set', function () {
    expect(Settings::get('bulk_upload_enabled'))->toBeTrue();
    Settings::set('bulk_upload_enabled', false);
    expect(Settings::get('bulk_upload_enabled'))->toBeFalse();
    Settings::set('bulk_upload_enabled', false);
    expect(\App\Models\Setting::count())->toBe(1);
});

it('binds the settings store as a singleton and caches reads per request', function () {
    expect(app(\App\Support\SettingsStore::class))->toBe(app(\App\Support\SettingsStore::class));

    \Illuminate\Support\Facades\DB::enableQueryLog();
    \Illuminate\Support\Facades\DB::flushQueryLog();
    Settings::get('college_name');
    Settings::get('college_name');
    expect(\Illuminate\Support\Facades\DB::getQueryLog())->toHaveCount(1);
});
