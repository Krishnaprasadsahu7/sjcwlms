<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Settings;
use App\Support\SettingsStore;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Settings::set('signup_enabled', true));

function openSignupData(array $over = []): array
{
    return array_merge(['name' => 'Ravi', 'roll_number' => 'R200', 'email' => 'ravi@college.edu',
        'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'], $over);
}

it('does not require approval by default', function () {
    expect(SettingsStore::DEFAULTS['signup_requires_approval'])->toBeFalse()
        ->and(Settings::get('signup_requires_approval'))->toBeFalse();
});

it('creates an active student who can log in straight away, with no email sent', function () {
    Notification::fake();
    $this->post('/register', openSignupData(['role' => 'super_admin']))
        ->assertRedirect('/login')
        ->assertSessionHas('status', 'Your account is ready. You can log in now.');
    $this->assertGuest();
    $u = User::where('email', 'ravi@college.edu')->sole();
    expect($u->status)->toBe(UserStatus::Active)->and($u->role)->toBe(Role::Student);
    Notification::assertNothingSent();

    $this->post('/login', ['email' => 'ravi@college.edu', 'password' => 'long-password-1'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($u);
    $this->get('/student')->assertOk();
});

it('still enforces the college email domain', function () {
    Settings::set('allowed_email_domains', ['college.edu']);
    $this->post('/register', openSignupData(['email' => 'x@gmail.com']))
        ->assertSessionHasErrors(['email' => 'Please use your college email address.']);
    expect(User::where('email', 'x@gmail.com')->exists())->toBeFalse();
});

it('keeps sign-ups pending when approval is switched on', function () {
    Settings::set('signup_requires_approval', true);
    $this->post('/register', openSignupData())
        ->assertRedirect('/login')
        ->assertSessionHas('status', 'Thanks! Your account is awaiting approval.');
    expect(User::where('email', 'ravi@college.edu')->sole()->status)->toBe(UserStatus::Pending);

    $this->post('/login', ['email' => 'ravi@college.edu', 'password' => 'long-password-1'])
        ->assertSessionHasErrors(['email' => 'Your account is awaiting approval.']);
    $this->assertGuest();

    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.approvals.index'))
        ->assertOk()->assertSee('ravi@college.edu');
});

it('leaves students who were already pending on the approvals page', function () {
    $p = User::factory()->student()->pending()->create();
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.approvals.index'))
        ->assertOk()->assertSee($p->email);
});

it('only mentions approval on the sign-up page when it is required', function () {
    $this->get('/register')->assertOk()->assertDontSee('An admin will approve your account');
    Settings::set('signup_requires_approval', true);
    $this->get('/register')->assertOk()->assertSee('An admin will approve your account before you can sign in.');
});

it('saves the approval switch from the settings page', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()
        ->assertSee('New sign-ups need approval')
        ->assertSee('When off, students can log in as soon as they sign up.')
        ->assertSee('Students can register with an allowed college email.')
        ->assertDontSee('wait for approval');

    $this->actingAs($admin)->put(route('admin.settings.update'), ['signup_requires_approval' => '1'])
        ->assertSessionHasNoErrors();
    expect(Settings::get('signup_requires_approval'))->toBeTrue();

    $this->actingAs($admin)->put(route('admin.settings.update'), ['signup_requires_approval' => '0'])
        ->assertSessionHasNoErrors();
    expect(Settings::get('signup_requires_approval'))->toBeFalse();

    $this->actingAs($admin)->put(route('admin.settings.update'), ['signup_requires_approval' => 'maybe'])
        ->assertSessionHasErrors('signup_requires_approval');
});
