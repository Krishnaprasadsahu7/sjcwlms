<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;

it('lets super admin create a department and audits it', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.departments.store'), ['name' => 'Pharmacology', 'code' => 'phar'])
        ->assertRedirect(route('admin.departments.index'));
    expect(Department::where('code', 'PHAR')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'department.created')->exists())->toBeTrue();
});

it('rejects duplicate codes regardless of case', function () {
    Department::factory()->create(['code' => 'PHAR']);
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.departments.store'), ['name' => 'X', 'code' => 'phar'])
        ->assertSessionHasErrors('code');
});

it('lets a dept admin edit only own department defaults', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->put(route('admin.departments.update', $own), ['default_watch_percent' => 90, 'name' => 'Hacked'])->assertRedirect();
    expect($own->fresh()->default_watch_percent)->toBe(90)->and($own->fresh()->name)->not->toBe('Hacked');
    $this->actingAs($admin)->get(route('admin.departments.edit', $other))->assertForbidden();
    $this->actingAs($admin)->put(route('admin.departments.update', $other), ['default_watch_percent' => 10])->assertForbidden();
});

it('forbids dept admins and faculty from creating or deactivating', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->deptAdmin($d)->create())->post(route('admin.departments.store'), ['name' => 'N', 'code' => 'NN'])->assertForbidden();
    $this->actingAs(User::factory()->faculty($d)->create())->post(route('admin.departments.deactivate', $d))->assertForbidden();
});

it('lets super admin update, deactivate and activate with audits', function () {
    $d = Department::factory()->create(['code' => 'AAA']);
    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->put(route('admin.departments.update', $d), ['name' => 'Renamed', 'code' => 'aaa'])->assertRedirect(route('admin.departments.index'));
    expect($d->fresh()->name)->toBe('Renamed');
    $this->actingAs($su)->post(route('admin.departments.deactivate', $d))->assertRedirect();
    expect($d->fresh()->active)->toBeFalse();
    $this->actingAs($su)->post(route('admin.departments.activate', $d))->assertRedirect();
    expect($d->fresh()->active)->toBeTrue();
    foreach (['department.updated', 'department.deactivated', 'department.activated'] as $a) {
        expect(AuditLog::where('action', $a)->exists())->toBeTrue();
    }
});

it('shows the index to super admin only', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.departments.index'))->assertOk()->assertSee($d->name);
    $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.departments.index'))->assertForbidden();
});

it('renders create and edit forms for permitted users', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.departments.create'))->assertOk();
    $this->actingAs(User::factory()->deptAdmin($d)->create())->get(route('admin.departments.edit', $d))->assertOk();
});

it('does not reactivate an inactive department when active is omitted on update', function () {
    $d = Department::factory()->create(['code' => 'BBB', 'active' => false]);
    $this->actingAs(User::factory()->superAdmin()->create())
        ->put(route('admin.departments.update', $d), ['name' => 'Only Name', 'code' => 'BBB'])
        ->assertRedirect(route('admin.departments.index'));
    expect($d->fresh()->active)->toBeFalse()->and($d->fresh()->name)->toBe('Only Name');
    $log = AuditLog::where('action', 'department.updated')->latest('id')->first();
    expect(json_encode($log->details))->not->toContain('active');
});
