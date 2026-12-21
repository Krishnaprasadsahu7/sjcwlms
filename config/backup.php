<?php

return [
    // Folder for `php artisan lms:backup`. Keep it outside both storage disks' roots so it is never
    // served or zipped into itself.
    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // The public web folder when it is not the app's own public/ (layout B: public_html next to the app).
    // Backup folders under it are refused as well, since anything there can be downloaded. Blank = not set.
    'web_root' => env('BACKUP_WEB_ROOT'),

    // How many backups (stamps) to keep; older ones are deleted after each run. At least 1.
    'keep' => max(1, (int) env('BACKUP_KEEP', 7)),

    // Tables backed up as structure only (their rows are throwaway).
    'skip_data' => ['sessions', 'cache', 'cache_locks'],

    // Daily run time, in config('lms.schedule_timezone').
    'time' => '01:30',
];
