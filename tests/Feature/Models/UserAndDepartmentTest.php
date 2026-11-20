<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\User;

it('casts role and status to enums', function () {
    $u = User::factory()->superAdmin()->create();
    expect($u->role)->toBe(Role::SuperAdmin)->and($u->status)->toBe(UserStatus::Active);
});

it('stores email lowercase', function () {
    expect(User::factory()->create(['email' => ' Asha@College.EDU '])->email)->toBe('asha@college.edu');
});

it('uppercases department code and applies defaults', function () {
    $d = Department::create(['name' => 'Pharmacology', 'code' => 'phar']);
    expect($d->code)->toBe('PHAR')
        ->and($d->fresh()->default_watch_percent)->toBe(80)
        ->and($d->fresh()->default_pass_percent)->toBe(50);
});

it('knows staff membership', function () {
    [$a, $b] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($a)->create();
    expect($admin->isStaffOf($a))->toBeTrue()->and($admin->isStaffOf($b))->toBeFalse();
});
