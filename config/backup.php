<?php

return [
    // Folder for `php artisan lms:backup`. Keep it outside both storage disks' roots so it is never
    // served or zipped into itself.
    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // How many backups (stamps) to keep; older ones are deleted after each run. At least 1.
    'keep' => max(1, (int) env('BACKUP_KEEP', 7)),

    // Tables backed up as structure only (their rows are throwaway).
    'skip_data' => ['sessions', 'cache', 'cache_locks'],

    // Daily run time, in config('lms.schedule_timezone').
    'time' => '01:30',
];
