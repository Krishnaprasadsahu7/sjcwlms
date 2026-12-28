<?php

use App\Models\Department;
use App\Models\User;
use App\Support\Health\SchedulerHeartbeat;

beforeEach(function () {
    $this->heartbeatPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-card-heartbeat-'.uniqid();
    $this->app->instance(SchedulerHeartbeat::class, new SchedulerHeartbeat($this->heartbeatPath));
});

afterEach(fn () => @unlink($this->heartbeatPath));

it('shows a System health card with a row per check to the super admin', function () {
    $response = $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertSee('System health')
        ->assertSee('php artisan lms:doctor')
        ->assertSee('Email'); // the Email card stays

    foreach (['php_version', 'extensions', 'memory_limit', 'upload_max_filesize', 'post_max_size', 'max_execution_time',
        'writable', 'app_key', 'app_debug', 'app_env', 'app_url', 'timezone', 'database', 'migrations', 'mail',
        'session_cookie', 'scheduler', 'queue', 'failed_jobs', 'backup', 'release', 'proxies', 'outbound_https'] as $key) {
        $response->assertSee('data-check="'.$key.'"', false);
    }
});

it('keeps the settings page to super admins', function () {
    $admin = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertForbidden();
});

it('never shows secrets on the card', function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'database.connections.mysql.password' => 'S3cret-DB-pass',
        'mail.mailers.smtp.password' => 'S3cret-mail',
        'services.youtube.key' => 'S3cret-youtube',
    ]);

    $html = $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.settings.edit'))->getContent();

    foreach ([base64_encode(str_repeat('k', 32)), 'S3cret-DB-pass', 'S3cret-mail', 'S3cret-youtube'] as $secret) {
        expect($html)->not->toContain($secret);
    }
});

it('shows the fix for a failing check', function () {
    config(['lms.schedule_timezone' => 'Mars/Base']);

    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.settings.edit'))
        ->assertSee('badge-danger', false)
        ->assertSee('SCHEDULE_TIMEZONE');
});
