<?php

use App\Services\Backup\DatabaseDumper;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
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

it('never zips the backup folder into itself', function () {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('local')->put('notes/a.pdf', 'a');
    $inside = Storage::disk('local')->path('backups');
    config(['backup.path' => $inside]);

    $this->artisan('lms:backup')->assertSuccessful();
    $this->artisan('lms:backup', ['--files-only' => true])->assertSuccessful();

    $zips = collect(backupFiles($inside))->filter(fn ($n) => str_ends_with($n, '.zip'))->sort()->values();
    $zip = new ZipArchive;
    $zip->open($inside.DIRECTORY_SEPARATOR.$zips->last());
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[] = $zip->getNameIndex($i);
    }
    $zip->close();
    expect($entries)->toBe(['private/notes/a.pdf']);
    File::deleteDirectory($inside);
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

it('is scheduled daily at 01:30 in the schedule timezone', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'lms:backup'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 1 * * *')
        ->and($event->timezone)->toBe(config('lms.schedule_timezone'))
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(180);
});
