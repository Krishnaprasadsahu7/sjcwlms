<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduler heartbeat: first, so it runs before the queue worker below; lms:doctor and the
// System health card read the file it writes to tell whether cron is running.
Schedule::command('lms:heartbeat')->everyMinute();

// One cron line (`schedule:run`) drives everything; the database queue is drained every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=5 --backoff=60,300,900')
    ->everyMinute()
    ->withoutOverlapping(10) // a 10-minute lock, so a killed scheduler can't stop email for the default 24 hours
    ->timezone(config('lms.schedule_timezone'));

// Daily YouTube re-check: flags private or missing lesson videos and emails each department once.
Schedule::command('lms:recheck-videos')
    ->dailyAt('02:00')
    ->withoutOverlapping(120)
    ->timezone(config('lms.schedule_timezone'));

// Optional Monday summary for department admins (does nothing unless switched on in Settings).
Schedule::command('lms:weekly-summary')
    ->weeklyOn(1, '08:00')
    ->withoutOverlapping()
    ->timezone(config('lms.schedule_timezone'));

// Daily backup: pure-PHP database dump plus a zip of stored files, keeping the newest config('backup.keep').
Schedule::command('lms:backup')
    ->dailyAt(config('backup.time'))
    ->withoutOverlapping(180)
    ->timezone(config('lms.schedule_timezone'));
