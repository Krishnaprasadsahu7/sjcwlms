<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// One cron line (`schedule:run`) drives everything; the database queue is drained every minute.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->timezone(config('lms.schedule_timezone'));

// Daily YouTube re-check: flags private or missing lesson videos and emails each department once.
Schedule::command('lms:recheck-videos')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->timezone(config('lms.schedule_timezone'));
