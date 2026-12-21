<?php

use App\Services\Backup\BackupManager;
use App\Services\Backup\DatabaseDumper;
use App\Services\Backup\StorageArchiver;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->backupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-backup-test-'.Str::random(8);
    config(['backup.path' => $this->backupDir]);
});

afterEach(function () {
    File::deleteDirectory($this->backupDir);
});

function backupFiles(string $dir): array
{
    $names = array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
    sort($names);

    return $names;
}

it('writes a database dump and a zip of both disks with the same stamp', function () {
    Storage::fake('local');
    Storage::fake('public');
    $cert = 'certificates/2026/'.Str::uuid().'.pdf';
    $cover = 'courses/covers/'.Str::uuid().'.webp';
    Storage::disk('local')->put($cert, '%PDF-1.4 test');
    Storage::disk('local')->put('.gitignore', '*');
    Storage::disk('public')->put($cover, 'webp-bytes');

    $this->artisan('lms:backup', ['--path' => $this->backupDir])
        ->expectsOutputToContain('-db.sql.gz')
        ->assertSuccessful();

    $names = backupFiles($this->backupDir);
    expect($names)->toHaveCount(2);
    expect($names[0])->toMatch('/^lms-backup-\d{8}-\d{6}-db\.sql\.gz$/');
    expect($names[1])->toBe(str_replace('-db.sql.gz', '-files.zip', $names[0]));

    $zip = new ZipArchive;
    $zip->open($this->backupDir.DIRECTORY_SEPARATOR.$names[1]);
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[] = $zip->getNameIndex($i);
    }
    expect($zip->getFromName('private/'.$cert))->toBe('%PDF-1.4 test');
    $zip->close();
    expect($entries)->toContain('private/'.$cert, 'public/'.$cover)
        ->and(collect($entries)->filter(fn ($e) => str_ends_with($e, '.gitignore')))->toBeEmpty();
});

it('refuses a backup folder inside either storage disk', function (string $disk) {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('notes/a.pdf', 'a');
    $inside = Storage::disk($disk)->path('backups');

    $this->artisan('lms:backup', ['--path' => $inside])
        ->expectsOutputToContain("can't be inside the '{$disk}' storage disk")
        ->assertFailed();
    expect(is_dir($inside))->toBeFalse();

    config(['backup.path' => $inside]);
    $this->artisan('lms:backup')->assertFailed();
    expect(is_dir($inside))->toBeFalse();
})->with(['local', 'public']);

it('refuses a backup folder that contains a storage disk', function (string $which) {
    Storage::fake('local');
    Storage::fake('public');
    $target = match ($which) {
        'disk parent' => dirname(rtrim(Storage::disk('local')->path(''), '/\\')),
        'storage' => storage_path(),
        'project root' => base_path(),
    };

    $this->artisan('lms:backup', ['--path' => $target])
        ->expectsOutputToContain('contains the')
        ->assertFailed();
    expect(collect(scandir($target))->filter(fn ($n) => str_starts_with($n, 'lms-backup-')))->toBeEmpty();
})->with(['disk parent', 'storage', 'project root']);

it('refuses a backup folder under the public web root', function () {
    $target = public_path('backups');

    $this->artisan('lms:backup', ['--path' => $target])
        ->expectsOutputToContain('public web folder')
        ->assertFailed();
    expect(is_dir($target))->toBeFalse();
});

it('refuses a backup folder under BACKUP_WEB_ROOT (layout B public_html)', function () {
    Storage::fake('local');
    Storage::fake('public');
    $webRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-webroot-'.Str::random(8);
    File::ensureDirectoryExists($webRoot);
    $target = $webRoot.DIRECTORY_SEPARATOR.'backups';

    try {
        config(['backup.web_root' => $webRoot]);
        $this->artisan('lms:backup', ['--path' => $target, '--db-only' => true])
            ->expectsOutputToContain('public web folder')
            ->assertFailed();
        expect(is_dir($target))->toBeFalse();

        // A blank setting refuses nothing extra.
        config(['backup.web_root' => '']);
        $this->artisan('lms:backup', ['--path' => $target, '--db-only' => true])->assertSuccessful();
        expect(backupFiles($target))->toHaveCount(1);
    } finally {
        File::deleteDirectory($webRoot);
    }
});

it('reads BACKUP_WEB_ROOT into config backup.web_root', function () {
    expect(file_get_contents(config_path('backup.php')))->toContain("env('BACKUP_WEB_ROOT')");
});

it('never zips the folder it writes to, nor config backup.path', function () {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('notes/a.pdf', 'a');
    Storage::disk('local')->put('target/lms-backup-20260101-000000-db.sql.gz', 'old dump');
    Storage::disk('local')->put('configured/old.zip', 'old zip');
    config(['backup.path' => Storage::disk('local')->path('configured')]);

    $zipPath = Storage::disk('local')->path('target').DIRECTORY_SEPARATOR.'out.zip';
    $result = app(StorageArchiver::class)->archive($zipPath);

    $zip = new ZipArchive;
    $zip->open($zipPath);
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[] = $zip->getNameIndex($i);
    }
    $zip->close();
    expect($entries)->toBe(['private/notes/a.pdf'])
        ->and($result['files'])->toBe(1);
});

it('prunes database dumps and file archives separately, so the newest dump always survives', function () {
    File::ensureDirectoryExists($this->backupDir);
    foreach ([1, 2, 3] as $day) {
        File::put($this->backupDir.sprintf('/lms-backup-202601%02d-013000-db.sql.gz', $day), 'x');
    }
    foreach (range(4, 9) as $day) {
        File::put($this->backupDir.sprintf('/lms-backup-202601%02d-013000-files.zip', $day), 'x');
    }

    $deleted = app(BackupManager::class)->prune($this->backupDir, 2);

    expect($deleted)->toBe(5)
        ->and(backupFiles($this->backupDir))->toBe([
            'lms-backup-20260102-013000-db.sql.gz',
            'lms-backup-20260103-013000-db.sql.gz',
            'lms-backup-20260108-013000-files.zip',
            'lms-backup-20260109-013000-files.zip',
        ]);
});

it('keeps only the newest N backups and nothing else is touched', function () {
    Storage::fake('local');
    Storage::fake('public');
    File::ensureDirectoryExists($this->backupDir);
    foreach (range(1, 9) as $day) {
        $stamp = sprintf('202601%02d-013000', $day);
        File::put($this->backupDir."/lms-backup-{$stamp}-db.sql.gz", 'x');
        File::put($this->backupDir."/lms-backup-{$stamp}-files.zip", 'x');
    }
    File::put($this->backupDir.'/notes.txt', 'keep me');
    File::put($this->backupDir.'/lms-backup-20250101-000000-db.sql.gz.bak', 'not ours');

    $this->artisan('lms:backup', ['--path' => $this->backupDir, '--keep' => 3])->assertSuccessful();

    $names = backupFiles($this->backupDir);
    expect($names)->toContain('notes.txt', 'lms-backup-20250101-000000-db.sql.gz.bak',
        'lms-backup-20260109-013000-db.sql.gz', 'lms-backup-20260109-013000-files.zip',
        'lms-backup-20260108-013000-db.sql.gz')
        ->not->toContain('lms-backup-20260107-013000-db.sql.gz', 'lms-backup-20260101-013000-files.zip');
    // the new pair + 2 newest fake pairs + 2 unrelated files
    expect($names)->toHaveCount(8);
});

it('rejects a --keep below 1', function () {
    $this->artisan('lms:backup', ['--path' => $this->backupDir, '--keep' => 0])->assertFailed();
});

it('writes db only or files only', function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->artisan('lms:backup', ['--db-only' => true])->assertSuccessful();
    expect(backupFiles($this->backupDir))->toHaveCount(1)
        ->and(backupFiles($this->backupDir)[0])->toEndWith('-db.sql.gz');

    File::deleteDirectory($this->backupDir);
    $this->artisan('lms:backup', ['--files-only' => true])->assertSuccessful();
    expect(backupFiles($this->backupDir))->toHaveCount(1)
        ->and(backupFiles($this->backupDir)[0])->toEndWith('-files.zip');

    $this->artisan('lms:backup', ['--files-only' => true, '--db-only' => true])->assertFailed();
});

it('exits 1 when the dump fails', function () {
    $this->app->instance(DatabaseDumper::class, new class extends DatabaseDumper
    {
        public function dump(string $gzPath, ?string $connection = null): array
        {
            throw new RuntimeException('dump broke');
        }
    });

    $this->artisan('lms:backup', ['--db-only' => true])
        ->expectsOutputToContain('Backup failed: dump broke')
        ->assertFailed();
    expect(backupFiles($this->backupDir))->toBe([]);
});

it('leaves no part file when the dump fails part-way', function () {
    File::ensureDirectoryExists($this->backupDir);
    config(['backup.skip_data' => 'not-an-array']); // makes the real dumper throw after it started writing

    $this->artisan('lms:backup', ['--db-only' => true])->assertFailed();

    expect(backupFiles($this->backupDir))->toBe([]);
});

it('never prints the database password', function () {
    Storage::fake('local');
    Storage::fake('public');
    config(['database.connections.mysql.password' => 'Sup3r-Secret-pw']);
    $this->app->instance(DatabaseDumper::class, new class extends DatabaseDumper
    {
        public function dump(string $gzPath, ?string $connection = null): array
        {
            throw new RuntimeException('Access denied using password Sup3r-Secret-pw');
        }
    });

    $this->artisan('lms:backup')
        ->doesntExpectOutputToContain('Sup3r-Secret-pw')
        ->expectsOutputToContain('***')
        ->assertFailed();
});

it('logs only the masked failure message', function () {
    config(['database.connections.mysql.password' => 'Sup3r-Secret-pw']);
    $this->app->instance(DatabaseDumper::class, new class extends DatabaseDumper
    {
        public function dump(string $gzPath, ?string $connection = null): array
        {
            throw new RuntimeException('Access denied using password Sup3r-Secret-pw');
        }
    });
    $logged = [];
    Log::listen(function ($event) use (&$logged) {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    $this->artisan('lms:backup', ['--db-only' => true])->assertFailed();

    expect(implode("\n", $logged))->toContain('lms:backup failed: Access denied using password ***')
        ->not->toContain('Sup3r-Secret-pw');
});

it('is scheduled daily at 01:30 in the schedule timezone', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'lms:backup'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 1 * * *')
        ->and($event->timezone)->toBe(config('lms.schedule_timezone'))
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(180);
});
