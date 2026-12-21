<?php

namespace App\Services\Backup;

use RuntimeException;

class BackupManager
{
    public const PATTERN = '/^lms-backup-(\d{8}-\d{6})-(db\.sql\.gz|files\.zip)$/';

    public function __construct(private DatabaseDumper $dumper, private StorageArchiver $archiver) {}

    /**
     * @return array{path: string, stamp: string, db: ?array{file: string, size: int, tables: int, rows: int, views_skipped: list<string>}, files: ?array{file: string, size: int, files: int, bytes: int}, files_skipped: ?string, pruned: int}
     */
    public function run(?string $path = null, bool $dbOnly = false, bool $filesOnly = false, ?int $keep = null): array
    {
        $path = rtrim($path ?? (string) config('backup.path'), '/\\');
        if (! is_dir($path) && ! @mkdir($path, 0750, true) && ! is_dir($path)) {
            throw new RuntimeException('Could not create the backup folder.');
        }

        $stamp = gmdate('Ymd-His');
        $result = ['path' => $path, 'stamp' => $stamp, 'db' => null, 'files' => null, 'files_skipped' => null, 'pruned' => 0];

        if (! $filesOnly) {
            $file = $path.DIRECTORY_SEPARATOR."lms-backup-{$stamp}-db.sql.gz";
            $result['db'] = ['file' => basename($file)] + $this->dumper->dump($file);
            $result['db']['size'] = filesize($file);
        }

        if (! $dbOnly) {
            if (StorageArchiver::available()) {
                $file = $path.DIRECTORY_SEPARATOR."lms-backup-{$stamp}-files.zip";
                $result['files'] = ['file' => basename($file)] + $this->archiver->archive($file);
                $result['files']['size'] = filesize($file);
            } elseif ($filesOnly) {
                throw new RuntimeException('The PHP zip extension is not installed, so files can\'t be backed up.');
            } else {
                $result['files_skipped'] = 'the PHP zip extension is not installed';
            }
        }

        $result['pruned'] = $this->prune($path, $keep ?? (int) config('backup.keep'));

        return $result;
    }

    /** Keeps the newest $keep stamps; deletes only files named like our own backups. Returns files deleted. */
    public function prune(string $path, int $keep): int
    {
        $keep = max(1, $keep);
        $byStamp = [];
        foreach (scandir($path) ?: [] as $name) {
            if (preg_match(self::PATTERN, $name, $m) && is_file($path.DIRECTORY_SEPARATOR.$name)) {
                $byStamp[$m[1]][] = $name;
            }
        }
        krsort($byStamp, SORT_STRING);

        $deleted = 0;
        foreach (array_slice($byStamp, $keep, null, true) as $names) {
            foreach ($names as $name) {
                if (@unlink($path.DIRECTORY_SEPARATOR.$name)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    /** @return array{stamp: string, db: ?string, files: ?string, at: int}|null newest backup that has a db dump */
    public function latest(?string $path = null): ?array
    {
        $path = rtrim($path ?? (string) config('backup.path'), '/\\');
        if (! is_dir($path)) {
            return null;
        }

        $stamps = [];
        foreach (scandir($path) ?: [] as $name) {
            if (preg_match(self::PATTERN, $name, $m) && $m[2] === 'db.sql.gz') {
                $stamps[] = $m[1];
            }
        }
        if ($stamps === []) {
            return null;
        }
        rsort($stamps, SORT_STRING);
        $stamp = $stamps[0];
        $db = $path.DIRECTORY_SEPARATOR."lms-backup-{$stamp}-db.sql.gz";
        $files = $path.DIRECTORY_SEPARATOR."lms-backup-{$stamp}-files.zip";

        return ['stamp' => $stamp, 'db' => $db, 'files' => is_file($files) ? $files : null, 'at' => (int) filemtime($db)];
    }
}
