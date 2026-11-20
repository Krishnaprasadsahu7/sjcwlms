<?php

it('shows the login page', function () {
    $this->get('/login')->assertOk()->assertSee('Log in');
});

it('redirects guests from the dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});
