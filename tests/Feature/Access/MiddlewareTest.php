<?php

use App\Enums\UserStatus;
use App\Models\User;

it('sends each role to its dashboard', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get('/dashboard')->assertRedirect('/admin');
    $this->actingAs(User::factory()->student()->create())->get('/dashboard')->assertRedirect('/student');
});

it('forbids students from admin area', function () {
    $this->actingAs(User::factory()->student()->create())->get('/admin')->assertForbidden();
});

it('forbids staff from student area', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get('/student')->assertForbidden();
});

it('logs out a user disabled mid-session', function () {
    $u = User::factory()->student()->create();
    $this->actingAs($u)->get('/student')->assertOk();
    $u->update(['status' => UserStatus::Disabled]);
    $this->get('/student')->assertRedirect('/login');
    $this->assertGuest();
});

it('refuses login for pending users', function () {
    $u = User::factory()->student()->pending()->create(['password' => bcrypt('secret-pass')]);
    $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass'])
        ->assertSessionHasErrors(['email' => 'Your account is awaiting approval.']);
    $this->assertGuest();
});

it('refuses login for disabled users', function () {
    $u = User::factory()->student()->disabled()->create(['password' => bcrypt('secret-pass')]);
    $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass'])
        ->assertSessionHasErrors(['email' => 'Your account is not active. Contact the administrator.']);
    $this->assertGuest();
});
