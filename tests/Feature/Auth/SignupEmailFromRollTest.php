<?php

use App\Models\User;
use App\Support\Settings;

beforeEach(function () {
    Settings::set('signup_enabled', true);
    Settings::set('allowed_email_domains', ['stjosephsvizag.com']);
});

function rollSignupData(array $over = []): array
{
    return array_merge(['name' => 'Ravi', 'roll_number' => '23CS101', 'email_local' => '23CS101',
        'email_domain' => 'stjosephsvizag.com',
        'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'], $over);
}

it('shows the college domain fixed after the email box', function () {
    $this->get('/register')->assertOk()
        ->assertSee('@stjosephsvizag.com')
        ->assertSee('name="email_local"', false)
        ->assertDontSee('name="email"', false);
});

it('offers a choice when several domains are allowed', function () {
    Settings::set('allowed_email_domains', ['stjosephsvizag.com', 'staff.stjosephsvizag.com']);
    $this->get('/register')->assertOk()
        ->assertSee('<select id="email_domain" name="email_domain"', false)
        ->assertSee('staff.stjosephsvizag.com');
});

it('keeps the full email box when no domain is set', function () {
    Settings::set('allowed_email_domains', []);
    $this->get('/register')->assertOk()
        ->assertSee('name="email"', false)
        ->assertDontSee('name="email_local"', false);
});

it('builds the email from the roll number part and the college domain', function () {
    $this->post('/register', rollSignupData())->assertRedirect('/login')->assertSessionHasNoErrors();
    expect(User::where('email', '23cs101@stjosephsvizag.com')->exists())->toBeTrue();
});

it('works when the domain is not sent, using the only allowed domain', function () {
    $this->post('/register', rollSignupData(['email_domain' => null]))->assertRedirect('/login');
    expect(User::where('email', '23cs101@stjosephsvizag.com')->exists())->toBeTrue();
});

it('refuses an @ or spaces in the roll number part', function (string $local) {
    $this->post('/register', rollSignupData(['email_local' => $local]))
        ->assertSessionHasErrors(['email']);
    expect(User::count())->toBe(0);
})->with(['a@gmail.com', 'two words', '', '-start', 'end.']);

it('refuses a domain that is not allowed', function () {
    $this->post('/register', rollSignupData(['email_domain' => 'gmail.com']))
        ->assertSessionHasErrors(['email' => 'Please use your college email address.']);
    expect(User::count())->toBe(0);
});

it('refuses an email that is already registered', function () {
    User::factory()->create(['email' => '23cs101@stjosephsvizag.com']);
    $this->post('/register', rollSignupData(['roll_number' => 'OTHER']))
        ->assertSessionHasErrors(['email']);
});

it('keeps the typed part after a failed sign-up', function () {
    $this->from('/register')->post('/register', rollSignupData(['email_local' => 'ravi.k', 'password_confirmation' => 'nope']))
        ->assertRedirect('/register');
    $this->get('/register')->assertSee('value="ravi.k"', false);
});
