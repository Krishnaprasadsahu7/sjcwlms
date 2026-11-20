<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('lets super admin appoint a department admin and sends set-password email', function () {
    Notification::fake();
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.staff.store'), ['name' => 'Dr Rao', 'email' => 'rao@college.edu', 'role' => 'dept_admin', 'department_id' => $d->id])
        ->assertRedirect();
    $u = User::where('email', 'rao@college.edu')->first();
    expect($u->role)->toBe(Role::DeptAdmin)->and($u->department_id)->toBe($d->id);
    Notification::assertSentTo($u, ResetPassword::class);
    expect(AuditLog::where('action', 'user.created')->exists())->toBeTrue();
});

it('lets dept admin add faculty only to own department', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f@c.edu', 'role' => 'faculty', 'department_id' => $other->id])->assertForbidden();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f2@c.edu', 'role' => 'dept_admin', 'department_id' => $own->id])->assertForbidden();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f4@c.edu', 'role' => 'super_admin'])->assertForbidden();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f3@c.edu', 'role' => 'faculty', 'department_id' => $own->id])->assertRedirect();
    expect(User::whereIn('email', ['f@c.edu', 'f2@c.edu', 'f4@c.edu'])->count())->toBe(0);
});

it('hides other departments staff from a dept admin', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $stranger = User::factory()->faculty($other)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->get(route('admin.staff.index'))->assertDontSee($stranger->email);
    $this->actingAs($admin)->get(route('admin.staff.edit', $stranger))->assertForbidden();
});

it('stops a dept admin updating, disabling or enabling users outside their reach', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $stranger = User::factory()->faculty($other)->create();
    $peer = User::factory()->deptAdmin($own)->create();
    $super = User::factory()->superAdmin()->create();
    foreach ([$stranger, $peer, $super] as $t) {
        $this->actingAs($admin)->put(route('admin.staff.update', $t), ['name' => 'X', 'email' => 'x'.$t->id.'@c.edu', 'role' => 'faculty', 'department_id' => $own->id])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.staff.disable', $t))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.staff.enable', $t))->assertForbidden();
    }
    expect($stranger->fresh()->department_id)->toBe($other->id)->and($peer->fresh()->status)->toBe(UserStatus::Active);
});

it('stops a dept admin moving own faculty to another department or promoting them', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $f = User::factory()->faculty($own)->create();
    $this->actingAs($admin)->put(route('admin.staff.update', $f), ['name' => $f->name, 'email' => $f->email, 'role' => 'faculty', 'department_id' => $other->id])->assertForbidden();
    $this->actingAs($admin)->put(route('admin.staff.update', $f), ['name' => $f->name, 'email' => $f->email, 'role' => 'dept_admin', 'department_id' => $own->id])->assertForbidden();
    expect($f->fresh()->department_id)->toBe($own->id)->and($f->fresh()->role)->toBe(Role::Faculty);
    $this->actingAs($admin)->put(route('admin.staff.update', $f), ['name' => 'Renamed', 'email' => $f->email, 'role' => 'faculty', 'department_id' => $own->id])->assertRedirect();
    expect($f->fresh()->name)->toBe('Renamed');
});

it('forbids faculty and students', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->faculty($d)->create())->get(route('admin.staff.index'))->assertForbidden();
    $this->actingAs(User::factory()->student()->create())->get(route('admin.staff.index'))->assertForbidden();
});

it('lets dept admin disable and enable own faculty with audit', function () {
    $d = Department::factory()->create();
    $admin = User::factory()->deptAdmin($d)->create();
    $f = User::factory()->faculty($d)->create();
    $this->actingAs($admin)->post(route('admin.staff.disable', $f))->assertRedirect();
    expect($f->fresh()->status)->toBe(UserStatus::Disabled);
    $this->actingAs($admin)->post(route('admin.staff.enable', $f))->assertRedirect();
    expect($f->fresh()->status)->toBe(UserStatus::Active)
        ->and(AuditLog::whereIn('action', ['user.disabled', 'user.enabled'])->count())->toBe(2);
});

it('lets super admin filter staff by department', function () {
    [$a, $b] = Department::factory()->count(2)->create();
    $fa = User::factory()->faculty($a)->create();
    $fb = User::factory()->faculty($b)->create();
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.staff.index', ['department_id' => $a->id]))
        ->assertSee($fa->email)->assertDontSee($fb->email);
});

it('lets super admin change a role and audits from/to', function () {
    $d = Department::factory()->create();
    $f = User::factory()->faculty($d)->create();
    $this->actingAs(User::factory()->superAdmin()->create())
        ->put(route('admin.staff.update', $f), ['name' => $f->name, 'email' => $f->email, 'role' => 'dept_admin', 'department_id' => $d->id])
        ->assertRedirect();
    expect($f->fresh()->role)->toBe(Role::DeptAdmin);
    $log = AuditLog::where('action', 'user.role_changed')->first();
    expect($log->details)->toMatchArray(['from' => 'faculty', 'to' => 'dept_admin']);
});

it('refuses to disable the last active super admin', function () {
    $only = User::factory()->superAdmin()->create();
    $this->actingAs($only)->post(route('admin.staff.disable', $only))->assertSessionHasErrors('status');
    expect($only->fresh()->status)->toBe(UserStatus::Active);
});

it('refuses to demote the last active super admin but allows it with another', function () {
    $d = Department::factory()->create();
    $only = User::factory()->superAdmin()->create();
    $payload = ['name' => $only->name, 'email' => $only->email, 'role' => 'dept_admin', 'department_id' => $d->id];
    $this->actingAs($only)->put(route('admin.staff.update', $only), $payload)->assertSessionHasErrors('role');
    expect($only->fresh()->role)->toBe(Role::SuperAdmin);
    User::factory()->superAdmin()->create();
    $this->actingAs($only)->put(route('admin.staff.update', $only), $payload)->assertRedirect();
    expect($only->fresh()->role)->toBe(Role::DeptAdmin);
});

it('keeps the staff member created and warns when the set-password email fails', function () {
    Password::shouldReceive('sendResetLink')->andThrow(new RuntimeException('smtp down'));
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.staff.store'), ['name' => 'Dr Rao', 'email' => 'rao@college.edu', 'role' => 'faculty', 'department_id' => $d->id])
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHas('warning', 'Staff member created, but the set-password email could not be sent. Use “Forgot password” to resend.');
    expect(User::where('email', 'rao@college.edu')->exists())->toBeTrue();
});
