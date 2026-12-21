<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Pure-PHP MySQL/MariaDB dump (no mysqldump), streamed into a gzip file so memory stays flat.
 * Uses the given Laravel connection's own PDO, so it sees the same data (and, in tests, the same transaction).
 */
class DatabaseDumper
{
    private const MAX_ROWS = 500;

    private const MAX_BYTES = 1_048_576;

    private const BINARY_TYPES = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob',
        'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon',
        'geometrycollection', 'geomcollection'];

    /** @return array{tables: int, rows: int, views_skipped: list<string>} */
    public function dump(string $gzPath, ?string $connection = null): array
    {
        $db = DB::connection($connection);
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('lms:backup supports MySQL and MariaDB only.');
        }

        set_time_limit(0);
        $pdo = $db->getPdo();
        $part = $gzPath.'.part';
        $fp = null;
        $originalZone = null;
        $ownTransaction = false;

        try {
            // PDO::quote() escapes with backslashes only while NO_BACKSLASH_ESCAPES is off; the dump replays with a
            // sql_mode that has it off, so a dump taken with it on would corrupt every backslash. Refuse instead.
            $sqlMode = (string) $pdo->query('SELECT @@session.sql_mode')->fetchColumn();
            if (str_contains(strtoupper($sqlMode), 'NO_BACKSLASH_ESCAPES')) {
                throw new RuntimeException('The database session uses NO_BACKSLASH_ESCAPES; remove it from sql_mode to back up.');
            }

            // Read TIMESTAMP values in UTC, matching the `SET time_zone` the dump replays with.
            $originalZone = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();
            $pdo->exec("SET time_zone = '+00:00'");

            // One consistent view of every table (InnoDB), unless the caller already holds a transaction.
            if ($db->transactionLevel() === 0 && ! $pdo->inTransaction()) {
                $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
                $ownTransaction = true;
            }

            $fp = gzopen($part, 'wb6');
            if ($fp === false) {
                $fp = null;
                throw new RuntimeException('Could not write '.basename($part).'.');
            }

            $result = $this->write($pdo, $fp);
            $handle = $fp;
            $fp = null;
            if (gzclose($handle) === false) {
                throw new RuntimeException('Could not finish '.basename($part).'.');
            }
            if (! rename($part, $gzPath)) {
                throw new RuntimeException('Could not rename '.basename($part).'.');
            }

            return $result;
        } catch (Throwable $e) {
            if ($fp !== null) {
                gzclose($fp);
            }
            @unlink($part);

            throw $e;
        } finally {
            if ($ownTransaction) {
                $pdo->exec('COMMIT'); // read-only; just ends the snapshot
            }
            if ($originalZone !== null) {
                $pdo->exec('SET time_zone = '.$pdo->quote($originalZone));
            }
        }
    }

    /**
     * @param  resource  $fp
     * @return array{tables: int, rows: int, views_skipped: list<string>}
     */
    private function write(PDO $pdo, $fp): array
    {
        $this->put($fp, implode("\n", [
            '-- College LMS backup',
            '-- Created '.gmdate('Y-m-d H:i:s').' UTC, app '.config('app.name').' '.(config('app.version') ?? ''),
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS=0;',
            'SET UNIQUE_CHECKS=0;',
            "SET time_zone='+00:00';",
            "SET sql_mode='NO_AUTO_VALUE_ON_ZERO';",
            '', '',
        ]));

        $tables = $views = [];
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
            if ($type === 'BASE TABLE') {
                $tables[] = $name;
            } else {
                $views[] = $name;
            }
        }
        sort($tables);
        sort($views);

        $skipData = config('backup.skip_data', []);
        $rows = 0;
        foreach ($tables as $table) {
            $create = $pdo->query('SHOW CREATE TABLE '.$this->id($table))->fetch(PDO::FETCH_NUM)[1];
            $this->put($fp, "DROP TABLE IF EXISTS {$this->id($table)};\n{$create};\n\n");

            if (! in_array($table, $skipData, true)) {
                $rows += $this->writeRows($pdo, $fp, $table);
            }
        }

        foreach ($views as $view) {
            // Views carry a DEFINER that shared hosting usually can't recreate; they are left out.
            $this->put($fp, "-- View {$view} not backed up (views are skipped).\n");
        }

        $this->put($fp, "\nSET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");

        return ['tables' => count($tables), 'rows' => $rows, 'views_skipped' => $views];
    }

    /** @param resource $fp */
    private function writeRows(PDO $pdo, $fp, string $table): int
    {
        $columns = [];
        foreach ($pdo->query('SHOW COLUMNS FROM '.$this->id($table))->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if (str_contains(strtoupper((string) $column['Extra']), 'GENERATED')) {
                continue; // generated columns are recomputed by the server and can't be inserted
            }
            $columns[$column['Field']] = strtolower((string) preg_replace('/[\s(].*$/s', '', $column['Type']));
        }
        if ($columns === []) {
            return 0;
        }
        $types = array_values($columns);
        $list = implode(', ', array_map($this->id(...), array_keys($columns)));
        $prefix = 'INSERT INTO '.$this->id($table).' ('.$list.') VALUES ';

        // Unbuffered, so rows stream from the server instead of being loaded into PHP memory all at once.
        // pdo_mysql only honours this as a connection attribute (not as a prepare() option).
        $wasBuffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

        $count = 0;
        $batch = [];
        $bytes = 0;
        $statement = null;
        try {
            $statement = $pdo->prepare('SELECT '.$list.' FROM '.$this->id($table));
            $statement->execute();

            while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                if ($count === 0) {
                    $this->streaming($pdo);
                }
                $values = [];
                foreach ($row as $i => $value) {
                    $values[] = $this->literal($pdo, $types[$i], $value);
                }
                $tuple = '('.implode(',', $values).')';
                $batch[] = $tuple;
                $bytes += strlen($tuple);
                $count++;

                if (count($batch) >= self::MAX_ROWS || $bytes >= self::MAX_BYTES) {
                    $this->put($fp, $prefix.implode(",\n", $batch).";\n");
                    $batch = [];
                    $bytes = 0;
                }
            }
        } finally {
            $statement?->closeCursor();
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $wasBuffered);
        }

        if ($batch !== []) {
            $this->put($fp, $prefix.implode(",\n", $batch).";\n");
        }
        if ($count > 0) {
            $this->put($fp, "\n");
        }

        return $count;
    }

    private function literal(PDO $pdo, string $type, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if ($type === 'bit') {
            // The binary protocol returns BIT as an integer, the text protocol as raw bytes.
            return is_int($value) ? (string) $value : ($value === '' ? "''" : '0x'.bin2hex($value));
        }
        if (in_array($type, self::BINARY_TYPES, true)) {
            return $value === '' ? "''" : '0x'.bin2hex((string) $value);
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            // 17 significant digits round-trip every double exactly, whatever `precision` is set to.
            return sprintf('%.17G', $value);
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $pdo->quote((string) $value);
    }

    /** Called once per table, while the unbuffered result is open (a seam for tests). */
    protected function streaming(PDO $pdo): void {}

    private function id(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /** @param resource $fp */
    private function put($fp, string $data): void
    {
        if (gzwrite($fp, $data) === false) {
            throw new RuntimeException('Could not write to the backup file (disk full?).');
        }
    }
}
