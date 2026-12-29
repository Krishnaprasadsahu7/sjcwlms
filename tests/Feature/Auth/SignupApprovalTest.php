<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Settings::set('signup_enabled', true);
    Settings::set('signup_requires_approval', true);
});

function signupData(array $over = []): array
{
    return array_merge(['name' => 'Asha', 'roll_number' => 'R100', 'email' => 'asha@college.edu',
        'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'], $over);
}

it('creates a pending student and does not log them in', function () {
    Settings::set('allowed_email_domains', ['college.edu']);
    $this->post('/register', signupData(['email' => 'Asha@College.EDU']))
        ->assertRedirect('/login')
        ->assertSessionHas('status', 'Thanks! Your account is awaiting approval.');
    $this->assertGuest();
    $u = User::where('email', 'asha@college.edu')->first();
    expect($u->status)->toBe(UserStatus::Pending)->and($u->role)->toBe(Role::Student);
});

it('rejects non-college email domains', function () {
    Settings::set('allowed_email_domains', ['college.edu']);
    $this->post('/register', signupData(['email' => 'x@gmail.com']))
        ->assertSessionHasErrors(['email' => 'Please use your college email address.']);
    expect(User::where('email', 'x@gmail.com')->exists())->toBeFalse();
});

it('allows any domain when the list is empty', function () {
    Settings::set('allowed_email_domains', []);
    $this->post('/register', signupData(['email' => 'x@gmail.com']))->assertRedirect('/login');
});

it('hides sign-up when disabled', function () {
    Settings::set('signup_enabled', false);
    $this->get('/register')->assertNotFound();
    $this->post('/register', signupData())->assertNotFound();
});

it('ignores role and status in the request', function () {
    $this->post('/register', signupData(['role' => 'super_admin', 'status' => 'active']))->assertRedirect('/login');
    $u = User::where('email', 'asha@college.edu')->first();
    expect($u->role)->toBe(Role::Student)->and($u->status)->toBe(UserStatus::Pending);
});

it('requires a unique roll number', function () {
    User::factory()->student()->create(['roll_number' => 'R100']);
    $this->post('/register', signupData())->assertSessionHasErrors('roll_number');
});

it('accepts only active departments or none', function () {
    $inactive = Department::factory()->create(['active' => false]);
    $this->post('/register', signupData(['department_id' => $inactive->id]))->assertSessionHasErrors('department_id');
    $active = Department::factory()->create();
    $this->post('/register', signupData(['department_id' => $active->id]))->assertRedirect('/login');
    expect(User::where('email', 'asha@college.edu')->first()->department_id)->toBe($active->id);
});

it('lets super admin approve, which activates and notifies', function () {
    Notification::fake();
    $p = User::factory()->student()->pending()->create();
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.approvals.approve', $p))->assertRedirect();
    expect($p->fresh()->status)->toBe(UserStatus::Active);
    Notification::assertSentTo($p, AccountApproved::class);
    expect(AuditLog::where('action', 'signup.approved')->exists())->toBeTrue();
});

it('lets super admin list and reject pending users', function () {
    $p = User::factory()->student()->pending()->create();
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get(route('admin.approvals.index'))->assertOk()->assertSee($p->email);
    $this->actingAs($admin)->post(route('admin.approvals.reject', $p))->assertRedirect();
    expect(User::find($p->id))->toBeNull();
    expect(AuditLog::where('action', 'signup.rejected')->first()->details['email'])->toBe($p->email);
});

it('404s when approving or rejecting a non-pending user', function () {
    $active = User::factory()->student()->create();
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->post(route('admin.approvals.approve', $active))->assertNotFound();
    $this->actingAs($admin)->post(route('admin.approvals.reject', $active))->assertNotFound();
});

it('forbids dept admins from approving', function () {
    $p = User::factory()->student()->pending()->create();
    $dept = $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create());
    $dept->post(route('admin.approvals.approve', $p))->assertForbidden();
    $dept->get(route('admin.approvals.index'))->assertForbidden();
});
