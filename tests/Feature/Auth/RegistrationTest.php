<?php

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Settings;

beforeEach(function () {
    Settings::set('signup_enabled', true);
    Settings::set('signup_requires_approval', true);
});

test('registration screen can be rendered', function () {
    $this->get('/register')->assertStatus(200);
});

test('new users can register and await approval', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'roll_number' => 'R1',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertGuest();
    $response->assertRedirect('/login');
    expect(User::where('email', 'test@example.com')->first()->status)->toBe(UserStatus::Pending);
});

test('registration is throttled', function () {
    for ($i = 0; $i < 6; $i++) {
        $this->post('/register', ['name' => '']);
    }
    $this->post('/register', ['name' => ''])->assertStatus(429);
});
