<?php

namespace App\Console\Commands;

use App\Services\Backup\SqlStatementReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

/**
 * Replays an `lms:backup` database dump into a database connection, one statement at a time.
 * Each backed-up table is dropped and recreated, so it always needs --force, and production also needs
 * a typed confirmation (or --no-interaction alongside --force).
 */
class Restore extends Command
{
    protected $signature = 'lms:restore
        {file : A .sql.gz from lms:backup (a path, or a file name in the backup folder)}
        {--force : Required: the restore replaces every table in the dump}
        {--database= : Connection to restore into (default: the default connection)}';

    protected $description = 'Restore a database backup made by lms:backup (replaces the tables it contains)';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file) && is_file(rtrim((string) config('backup.path'), '/\\').DIRECTORY_SEPARATOR.$file)) {
            $file = rtrim((string) config('backup.path'), '/\\').DIRECTORY_SEPARATOR.$file;
        }
        if (! is_file($file) || ! str_ends_with($file, '.sql.gz')) {
            $this->error('No .sql.gz backup found at that path.');

            return self::FAILURE;
        }

        $connection = $this->option('database') ?: config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        $this->line('Tip: if the current data might still be needed, run php artisan lms:backup --db-only first.');

        if (! $this->option('force')) {
            $this->error("Restoring drops and recreates every table in the backup in the \"{$database}\" database. Re-run with --force to go ahead.");

            return self::FAILURE;
        }

        if ($this->laravel->environment('production') && $this->input->isInteractive()
            && ! $this->confirm("This is production. Replace the tables in \"{$database}\" with ".basename($file).'?', false)) {
            $this->warn('Restore cancelled; nothing was changed.');

            return self::FAILURE;
        }

        set_time_limit(0);
        $pdo = null;
        $count = 0;
        try {
            $pdo = DB::connection($connection)->getPdo();
            foreach (SqlStatementReader::fromGzip($file) as $statement) {
                $pdo->exec($statement);
                $count++;
            }
        } catch (Throwable $e) {
            $this->error(sprintf('Restore stopped at statement %d: %s', $count + 1, $this->safeError($e)));
            $this->error('The database may be partly restored; fix the cause and run the restore again.');

            return self::FAILURE;
        } finally {
            try {
                $pdo?->exec('SET FOREIGN_KEY_CHECKS=1');
                $pdo?->exec('SET UNIQUE_CHECKS=1');
            } catch (Throwable) {
                // the connection is being dropped below anyway
            }
            DB::purge($connection); // the dump changed this session's sql_mode and time zone
        }

        $this->info(sprintf('Restored %s into "%s" (%d statements).', basename($file), $database, $count));
        $this->line('Next: php artisan migrate --force (for a backup from an older release), then php artisan optimize:clear.');

        return self::SUCCESS;
    }

    /**
     * Error code plus the message up to its first quoted value: MySQL messages quote row data
     * ("Duplicate entry '…'"), which must not end up on screen or in logs. Passwords are masked too.
     */
    private function safeError(Throwable $e): string
    {
        $message = $e->getMessage();
        $cut = strcspn($message, "'\"`");
        $short = trim(substr($message, 0, min($cut, 120)));
        if ($cut < strlen($message)) {
            $short .= ' …';
        }
        foreach (config('database.connections') as $connection) {
            $password = (string) ($connection['password'] ?? '');
            if ($password !== '') {
                $short = str_replace($password, '***', $short);
            }
        }
        $code = $e instanceof PDOException ? ' (code '.($e->errorInfo[1] ?? $e->getCode()).')' : '';

        return $short.$code;
    }
}
