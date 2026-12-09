<?php

use App\Models\Department;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\QueuedResetPassword;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

it('queues the set-password email for new staff', function () {
    Notification::fake();
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.staff.store'), ['name' => 'Dr Rao', 'email' => 'rao@college.edu', 'role' => 'dept_admin', 'department_id' => $d->id])
        ->assertRedirect()
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'queued'));
    $user = User::where('email', 'rao@college.edu')->first();
    Notification::assertSentTo($user, QueuedResetPassword::class);
    expect(new QueuedResetPassword('t'))->toBeInstanceOf(ShouldQueue::class)
        ->and((new QueuedResetPassword('t'))->afterCommit)->toBeTrue();
});

it('queues the approval email', function () {
    Notification::fake();
    $u = User::factory()->student()->create(['status' => 'pending']);
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.approvals.approve', $u))->assertRedirect();
    Notification::assertSentTo($u, AccountApproved::class);
    expect(new AccountApproved)->toBeInstanceOf(ShouldQueue::class)
        ->and((new AccountApproved)->afterCommit)->toBeTrue();
});

it('schedules the queue worker and the jobs', function () {
    $events = collect(app(Schedule::class)->events());
    $expected = ['queue:work' => '* * * * *', 'lms:recheck-videos' => '0 2 * * *', 'lms:weekly-summary' => '0 8 * * 1'];

    foreach ($expected as $command => $expression) {
        $matches = $events->filter(fn ($e) => str_contains($e->command, $command));
        expect($matches)->toHaveCount(1);
        $event = $matches->first();
        expect($event->expression)->toBe($expression)
            ->and($event->timezone)->toBe(config('lms.schedule_timezone'));
    }
    expect($events->first(fn ($e) => str_contains($e->command, 'queue:work'))->command)
        ->toContain('--stop-when-empty')->toContain('--tries=5')->toContain('--backoff=60,300,900');
    expect($events->first(fn ($e) => str_contains($e->command, 'queue:work'))->expiresAt)->toBe(10)
        ->and($events->first(fn ($e) => str_contains($e->command, 'lms:recheck-videos'))->expiresAt)->toBe(120);
});

it('sends a test email to the super admin and reports failure without secrets', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->post(route('admin.settings.test-email'))
        ->assertRedirect(route('admin.settings.edit'))
        ->assertSessionHas('status');
    $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1)
        ->and($sent->first()->getOriginalMessage()->getTo()[0]->getAddress())->toBe($admin->email);

    config(['mail.mailers.smtp.password' => 'sup3r-secret-pw']);
    Mail::shouldReceive('raw')->andThrow(new RuntimeException('Connection refused sup3r-secret-pw'));
    $response = $this->actingAs($admin)->post(route('admin.settings.test-email'))
        ->assertRedirect(route('admin.settings.edit'))
        ->assertSessionHas('warning');
    expect(session('warning'))->not->toContain('sup3r-secret-pw');
});

it('forbids the test email for a department admin', function () {
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())
        ->post(route('admin.settings.test-email'))->assertForbidden();
});

it('still creates staff and shows a warning when queueing the email throws', function () {
    Password::shouldReceive('sendResetLink')->andThrow(new RuntimeException('queue down'));
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.staff.store'), ['name' => 'Dr Rao', 'email' => 'rao@college.edu', 'role' => 'super_admin'])
        ->assertRedirect()
        ->assertSessionHas('warning');
    expect(User::where('email', 'rao@college.edu')->exists())->toBeTrue();
});
