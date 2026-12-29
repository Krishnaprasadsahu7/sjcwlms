<?php

/** Loads config/backup.php fresh with the given env values ('' = present but blank, null = absent). */
function backupConfigWith(array $env): array
{
    foreach ($env as $key => $value) {
        if ($value === null) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        } else {
            $_SERVER[$key] = $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }

    try {
        return require config_path('backup.php');
    } finally {
        foreach (array_keys($env) as $key) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        }
    }
}

it('uses the default backup folder when BACKUP_PATH is blank', function () {
    // .env.production.example ships "BACKUP_PATH=" (blank); that must not mean "no folder".
    expect(backupConfigWith(['BACKUP_PATH' => ''])['path'])->toBe(storage_path('app/backups'));
});

it('uses the default backup folder when BACKUP_PATH is missing', function () {
    expect(backupConfigWith(['BACKUP_PATH' => null])['path'])->toBe(storage_path('app/backups'));
});

it('uses BACKUP_PATH when it is set', function () {
    expect(backupConfigWith(['BACKUP_PATH' => '/srv/lms-backups'])['path'])->toBe('/srv/lms-backups');
});

it('keeps 7 backups when BACKUP_KEEP is blank', function () {
    expect(backupConfigWith(['BACKUP_KEEP' => ''])['keep'])->toBe(7)
        ->and(backupConfigWith(['BACKUP_KEEP' => '3'])['keep'])->toBe(3)
        ->and(backupConfigWith(['BACKUP_KEEP' => '0'])['keep'])->toBe(1);
});
