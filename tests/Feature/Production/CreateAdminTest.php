<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

const GOOD_PASSWORD = 'Correct-Horse-42';

function faculty(): User
{
    $dept = Department::create(['code' => 'PHAR', 'name' => 'Pharmacology', 'active' => true]);

    return User::create([
        'name' => 'Fay Faculty',
        'email' => 'fay@college.test',
        'password' => 'Old-Password-99',
        'email_verified_at' => now(),
        'role' => Role::Faculty,
        'status' => UserStatus::Active,
        'department_id' => $dept->id,
    ]);
}

it('creates an active super admin from options', function () {
    $this->artisan('lms:create-admin', [
        '--name' => 'Asha Admin',
        '--email' => 'Asha@College.Test',
        '--password' => GOOD_PASSWORD,
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Super admin asha@college.test created.')
        ->doesntExpectOutputToContain(GOOD_PASSWORD)
        ->assertSuccessful();

    $user = User::firstWhere('email', 'asha@college.test');
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Asha Admin')
        ->and($user->role)->toBe(Role::SuperAdmin)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->department_id)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check(GOOD_PASSWORD, $user->password))->toBeTrue();

    $log = AuditLog::firstWhere('action', 'admin.created_cli');
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBeNull()
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->details)->toBe(['email' => 'asha@college.test'])
        ->and(json_encode($log->details))->not->toContain(GOOD_PASSWORD);
});

it('prompts for missing values', function () {
    $this->artisan('lms:create-admin')
        ->expectsQuestion('Name', 'Asha Admin')
        ->expectsQuestion('Email', 'asha@college.test')
        ->expectsQuestion('Password', GOOD_PASSWORD)
        ->expectsQuestion('Confirm password', GOOD_PASSWORD)
        ->doesntExpectOutputToContain(GOOD_PASSWORD)
        ->assertSuccessful();

    expect(User::firstWhere('email', 'asha@college.test')?->role)->toBe(Role::SuperAdmin);
});

it('refuses a mismatched password confirmation', function () {
    $this->artisan('lms:create-admin', ['--name' => 'Asha Admin', '--email' => 'asha@college.test'])
        ->expectsQuestion('Password', GOOD_PASSWORD)
        ->expectsQuestion('Confirm password', 'Something-Else-42')
        ->expectsOutputToContain('The passwords do not match.')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('refuses weak passwords', function (string $password) {
    $this->artisan('lms:create-admin', [
        '--name' => 'Asha Admin',
        '--email' => 'ashaadmin@college.test',
        '--password' => $password,
        '--no-interaction' => true,
    ])
        // "password" itself appears in the validation messages, so only the real secrets are checked.
        ->when($password !== 'password', fn ($command) => $command->doesntExpectOutputToContain($password))
        ->assertFailed();

    expect(User::count())->toBe(0)->and(AuditLog::count())->toBe(0);
})->with([
    'too short' => 'short1A',
    'no capitals' => 'alllowercase123',
    'no digits' => 'NoDigitsHere!!',
    'digits only' => '123456789012',
    'the sample password' => 'password',
    'contains the email local part' => 'Xx-AshaAdmin-2026',
]);

it('refuses invalid names and emails', function (array $options) {
    $this->artisan('lms:create-admin', $options + [
        '--name' => 'Asha Admin',
        '--email' => 'asha@college.test',
        '--password' => GOOD_PASSWORD,
        '--no-interaction' => true,
    ])->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'bad email' => [['--email' => 'not-an-email']],
    'long name' => [['--name' => str_repeat('a', 256)]],
    'blank name' => [['--name' => '   ']],
]);

it('refuses an existing email without --promote', function () {
    $user = faculty();
    $hash = $user->password;

    $this->artisan('lms:create-admin', [
        '--name' => 'Someone',
        '--email' => 'FAY@college.test',
        '--password' => GOOD_PASSWORD,
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('An account with this email already exists. Use --promote to make it a super admin.')
        ->assertFailed();

    $user->refresh();
    expect($user->role)->toBe(Role::Faculty)
        ->and($user->password)->toBe($hash)
        ->and($user->department_id)->not->toBeNull()
        ->and($user->name)->toBe('Fay Faculty')
        ->and(AuditLog::count())->toBe(0);
});

it('promotes an existing user and keeps the password when none is given', function () {
    $user = faculty();
    $hash = $user->password;
    $course = Course::create(['department_id' => $user->department_id, 'title' => 'Pharmacology 101', 'status' => 'draft']);
    $user->assignedCourses()->attach($course);
    $user->update(['status' => UserStatus::Disabled]);

    $this->artisan('lms:create-admin', ['--email' => 'fay@college.test', '--promote' => true, '--no-interaction' => true])
        ->expectsOutputToContain('fay@college.test is now an active super admin.')
        ->assertSuccessful();

    $user->refresh();
    expect($user->role)->toBe(Role::SuperAdmin)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->department_id)->toBeNull()
        ->and($user->assignedCourses()->count())->toBe(0)
        ->and($user->password)->toBe($hash)
        ->and($user->name)->toBe('Fay Faculty');

    $log = AuditLog::firstWhere('action', 'admin.promoted_cli');
    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBeNull()
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->details['from_role'])->toBe('faculty')
        ->and($log->details['password_changed'])->toBeFalse();
});

it('promotes an existing user and changes the password when given', function () {
    $user = faculty();

    $this->artisan('lms:create-admin', [
        '--email' => 'fay@college.test',
        '--password' => GOOD_PASSWORD,
        '--promote' => true,
        '--no-interaction' => true,
    ])->doesntExpectOutputToContain(GOOD_PASSWORD)->assertSuccessful();

    expect(Hash::check(GOOD_PASSWORD, $user->refresh()->password))->toBeTrue()
        ->and(AuditLog::firstWhere('action', 'admin.promoted_cli')->details['password_changed'])->toBeTrue();
});

it('asks for a new password when promoting interactively, blank keeps it', function () {
    $user = faculty();
    $hash = $user->password;

    $this->artisan('lms:create-admin', ['--promote' => true])
        ->expectsQuestion('Email', 'fay@college.test')
        ->expectsQuestion('New password (leave blank to keep)', '')
        ->assertSuccessful();

    expect($user->refresh()->password)->toBe($hash)
        ->and($user->role)->toBe(Role::SuperAdmin);
});

it('refuses a weak new password when promoting', function () {
    $user = faculty();

    $this->artisan('lms:create-admin', [
        '--email' => 'fay@college.test',
        '--password' => 'password',
        '--promote' => true,
        '--no-interaction' => true,
    ])->assertFailed();

    expect($user->refresh()->role)->toBe(Role::Faculty);
});

it('fails without interaction when a value is missing', function (array $options, string $missing) {
    $this->artisan('lms:create-admin', $options + ['--no-interaction' => true])
        ->expectsOutputToContain($missing)
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'no password' => [['--name' => 'Asha Admin', '--email' => 'asha@college.test'], '--password'],
    'no name' => [['--email' => 'asha@college.test', '--password' => GOOD_PASSWORD], '--name'],
    'no email' => [['--name' => 'Asha Admin', '--password' => GOOD_PASSWORD], '--email'],
]);

it('works on an empty database and the new admin can sign in', function () {
    expect(Setting::count())->toBe(0)->and(Department::count())->toBe(0)->and(User::count())->toBe(0);

    $this->artisan('lms:create-admin', [
        '--name' => 'Asha Admin',
        '--email' => 'asha@college.test',
        '--password' => GOOD_PASSWORD,
        '--no-interaction' => true,
    ])->assertSuccessful();

    $this->get('/login')->assertOk();
    $this->post('/login', ['email' => 'asha@college.test', 'password' => GOOD_PASSWORD])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticated();
    $this->get('/dashboard')->assertRedirect('/admin');
    $this->get('/admin')->assertOk();
});

it('refuses to promote a student account', function (UserStatus $status) {
    $student = User::create([
        'name' => 'Sam Student',
        'email' => 'sam@college.test',
        'password' => 'Old-Password-99',
        'role' => Role::Student,
        'status' => $status,
    ]);
    $hash = $student->password;

    $this->artisan('lms:create-admin', [
        '--email' => 'sam@college.test',
        '--password' => GOOD_PASSWORD,
        '--promote' => true,
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('This is a student account. Use a different email for the super admin.')
        ->assertFailed();

    $student->refresh();
    expect($student->role)->toBe(Role::Student)
        ->and($student->status)->toBe($status)
        ->and($student->password)->toBe($hash)
        ->and(AuditLog::count())->toBe(0);
})->with(['active student' => UserStatus::Active, 'pending sign-up' => UserStatus::Pending]);

it('ignores an email name shorter than three characters in the password check', function () {
    $this->artisan('lms:create-admin', [
        '--name' => 'A Admin',
        '--email' => 'a@x.edu',
        '--password' => 'Strong-Pass-2026',
        '--no-interaction' => true,
    ])->assertSuccessful();

    expect(User::firstWhere('email', 'a@x.edu')?->role)->toBe(Role::SuperAdmin);
});
