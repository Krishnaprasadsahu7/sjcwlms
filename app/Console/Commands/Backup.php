<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Database dump (pure PHP, no mysqldump) plus a zip of both storage disks, then retention.
 * Works on shared hosting from the scheduler; never prints database credentials.
 */
class Backup extends Command
{
    protected $signature = 'lms:backup
        {--path= : Folder to write to (default: config backup.path)}
        {--keep= : Backups to keep; older ones are deleted (default: config backup.keep)}
        {--db-only : Back up the database only}
        {--files-only : Back up the stored files only}';

    protected $description = 'Back up the database and stored files, and delete backups beyond the newest N';

    public function handle(BackupManager $manager): int
    {
        if ($this->option('db-only') && $this->option('files-only')) {
            $this->error('Use --db-only or --files-only, not both.');

            return self::FAILURE;
        }

        $keep = $this->option('keep');
        if ($keep !== null && (! ctype_digit((string) $keep) || (int) $keep < 1)) {
            $this->error('--keep must be a whole number of at least 1.');

            return self::FAILURE;
        }

        $started = microtime(true);
        try {
            $result = $manager->run(
                $this->option('path') ?: null,
                (bool) $this->option('db-only'),
                (bool) $this->option('files-only'),
                $keep === null ? null : (int) $keep,
            );
        } catch (Throwable $e) {
            $message = $this->safeMessage($e);
            // Log the masked text only: the raw exception could carry credentials from a driver message.
            Log::error('lms:backup failed: '.$message, ['exception' => $e::class, 'at' => $e->getFile().':'.$e->getLine()]);
            $this->error('Backup failed: '.$message);

            return self::FAILURE;
        }

        $this->info('Backup written to '.$result['path']);
        if ($db = $result['db']) {
            $this->line(sprintf('  %s  %s  (%d tables, %d rows)', $db['file'], $this->size($db['size']), $db['tables'], $db['rows']));
            if ($db['views_skipped'] !== []) {
                $this->warn('  Views not backed up: '.implode(', ', $db['views_skipped']));
            }
        }
        if ($files = $result['files']) {
            $this->line(sprintf('  %s  %s  (%d files)', $files['file'], $this->size($files['size']), $files['files']));
        }
        if ($result['files_skipped']) {
            $this->warn('  Files not backed up: '.$result['files_skipped'].'.');
        }
        $this->line(sprintf('  Removed %d old backup file(s). Took %.1fs.', $result['pruned'], microtime(true) - $started));

        return self::SUCCESS;
    }

    /** Human size without the intl extension (often missing on shared hosting). */
    private function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return $i === 0 ? $bytes.' B' : sprintf('%.1f %s', $value, $units[$i]);
    }

    /** Exception text with any configured database password masked, just in case a driver echoes it. */
    private function safeMessage(Throwable $e): string
    {
        $message = $e->getMessage();
        foreach (config('database.connections') as $connection) {
            $password = (string) ($connection['password'] ?? '');
            if ($password !== '') {
                $message = str_replace($password, '***', $message);
            }
        }

        return $message;
    }
}
