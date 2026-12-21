<?php

use App\Support\Health\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->heartbeatPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-heartbeat-'.uniqid();
    $this->app->instance(SchedulerHeartbeat::class, new SchedulerHeartbeat($this->heartbeatPath));
});

afterEach(fn () => @unlink($this->heartbeatPath));

it('writes the current time when lms:heartbeat runs', function () {
    $this->artisan('lms:heartbeat')->assertSuccessful();

    $written = CarbonImmutable::parse(trim(file_get_contents($this->heartbeatPath)));
    expect(abs($written->diffInSeconds(now())))->toBeLessThan(5)
        ->and(app(SchedulerHeartbeat::class)->last()?->getTimestamp())->toBe($written->getTimestamp());
});

it('reports no heartbeat for a missing or garbage file', function () {
    $beat = app(SchedulerHeartbeat::class);
    expect($beat->last())->toBeNull();

    file_put_contents($this->heartbeatPath, 'not a time');
    expect($beat->last())->toBeNull();

    file_put_contents($this->heartbeatPath, '');
    expect($beat->last())->toBeNull();
});

it('is a singleton with the default path under storage/framework', function () {
    $this->app->forgetInstance(SchedulerHeartbeat::class);

    expect(app(SchedulerHeartbeat::class))->toBe(app(SchedulerHeartbeat::class))
        ->and(app(SchedulerHeartbeat::class)->path())->toBe(storage_path('framework/schedule-heartbeat'));
});

it('schedules the heartbeat every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'lms:heartbeat'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *');
});
