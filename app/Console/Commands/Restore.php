<?php

namespace App\Console\Commands;

use App\Services\Backup\SqlStatementReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use Throwable;

/**
 * Replays an `lms:backup` database dump into a database connection, one statement at a time.
 * Each backed-up table is dropped and recreated, so it always needs --force, and production also needs
 * a typed confirmation (or --no-interaction alongside --force). Tables in the database that the dump does not
 * hold are left alone (with a warning listing them), or dropped first with --drop-others.
 */
class Restore extends Command
{
    protected $signature = 'lms:restore
        {file : A .sql.gz from lms:backup (a path, or a file name in the backup folder)}
        {--force : Required: the restore replaces every table in the dump}
        {--database= : Connection to restore into (default: the default connection)}
        {--drop-others : Also drop tables that are not in the backup (needs --force)}';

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

            $others = $this->tablesNotInDump($pdo, $file);
            if ($others !== [] && $this->option('drop-others')) {
                $this->warn(sprintf('Dropping %d %s that %s not in the backup: %s',
                    count($others), Str::plural('table', count($others)), count($others) === 1 ? 'is' : 'are', implode(', ', $others)));
                $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                foreach ($others as $table) {
                    $pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $table).'`');
                }
            } elseif ($others !== []) {
                $this->warn(sprintf('%d %s not in the backup and will remain: %s (add --drop-others to drop them).',
                    count($others), count($others) === 1 ? 'table is' : 'tables are', implode(', ', $others)));
            }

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
     * Base tables in the target database that the dump neither drops nor creates (views are left alone).
     *
     * @return list<string>
     */
    private function tablesNotInDump(PDO $pdo, string $file): array
    {
        $inDump = [];
        foreach (SqlStatementReader::fromGzip($file) as $statement) {
            if (preg_match('/^\s*(?:DROP\s+TABLE\s+IF\s+EXISTS|CREATE\s+TABLE)\s+`((?:[^`]|``)+)`/i', $statement, $m)) {
                $inDump[strtolower(str_replace('``', '`', $m[1]))] = true;
            }
        }

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0);
        $others = array_values(array_filter($tables, fn (string $table) => ! isset($inDump[strtolower($table)])));
        sort($others, SORT_STRING);

        return $others;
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
