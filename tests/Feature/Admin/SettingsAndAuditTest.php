<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Support\Settings;

it('saves settings with normalised domains and audits', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->put(route('admin.settings.update'), [
        'college_name' => 'City College', 'signup_enabled' => '1', 'bulk_upload_enabled' => '1',
        'allowed_email_domains' => "@College.EDU\n student.college.edu \n",
    ])->assertRedirect();
    expect(Settings::get('allowed_email_domains'))->toBe(['college.edu', 'student.college.edu'])
        ->and(Settings::get('college_name'))->toBe('City College')
        ->and(AuditLog::where('action', 'settings.updated')->exists())->toBeTrue();
});

it('rejects invalid domains and missing college name', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->put(route('admin.settings.update'), [
        'college_name' => '', 'allowed_email_domains' => "not a domain\n",
    ])->assertSessionHasErrors(['college_name', 'allowed_email_domains']);
});

it('restricts settings and audit log to super admin', function () {
    $admin = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertForbidden();
    $this->actingAs($admin)->put(route('admin.settings.update'), ['college_name' => 'X'])->assertForbidden();
    $this->actingAs($admin)->get(route('admin.audit.index'))->assertForbidden();
});

it('lists and filters the audit log for super admin', function () {
    $su = User::factory()->superAdmin()->create();
    AuditLog::create(['user_id' => $su->id, 'action' => 'department.created']);
    AuditLog::create(['user_id' => null, 'action' => 'settings.updated']);
    $this->actingAs($su)->get(route('admin.audit.index'))->assertOk()
        ->assertSee('<td>department.created</td>', false)->assertSee('<td>settings.updated</td>', false);
    $this->actingAs($su)->get(route('admin.audit.index', ['action' => 'settings.updated']))->assertOk()
        ->assertDontSee('<td>department.created</td>', false);
    $this->actingAs($su)->get(route('admin.settings.edit'))->assertOk();
});

it('shows role-appropriate navigation links', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.dashboard'))
        ->assertSee(route('admin.settings.edit'))->assertSee(route('admin.audit.index'));
    $this->actingAs(User::factory()->faculty($d)->create())->get(route('admin.dashboard'))
        ->assertSee(route('admin.students.index'))->assertDontSee(route('admin.settings.edit'))
        ->assertDontSee(route('admin.staff.index'));
});

it('seeds a usable local dataset', function () {
    $this->seed();
    expect(User::where('email', 'admin@college.test')->first()->isSuperAdmin())->toBeTrue()
        ->and(Department::count())->toBe(2)
        ->and(User::where('role', 'student')->count())->toBe(10)
        ->and(Settings::get('allowed_email_domains'))->toBe(['college.test']);
});

it('shows the APP_URL that emails use, and warns when it is not a public https address', function () {
    $admin = User::factory()->superAdmin()->create();
    config(['app.url' => 'https://lms.college.edu/portal']);
    $this->actingAs($admin)->get(route('admin.settings.edit'))
        ->assertSee('Links in emails use')->assertSee('https://lms.college.edu/portal')->assertDontSee('check APP_URL');

    config(['app.url' => 'http://localhost']);
    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertSee('http://localhost')->assertSee('check APP_URL');
});
