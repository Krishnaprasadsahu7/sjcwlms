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

    private const BINARY_TYPES = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit',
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
        $fp = gzopen($part, 'wb6');
        if ($fp === false) {
            throw new RuntimeException('Could not write '.basename($part).'.');
        }

        // Read TIMESTAMP values in UTC, matching the `SET time_zone` the dump replays with.
        $originalZone = $pdo->query('SELECT @@session.time_zone')->fetchColumn();
        $pdo->exec("SET time_zone = '+00:00'");

        try {
            $result = $this->write($pdo, $fp);
            if (gzclose($fp) === false) {
                throw new RuntimeException('Could not finish '.basename($part).'.');
            }
            $fp = null;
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
            $pdo->exec('SET time_zone = '.$pdo->quote((string) $originalZone));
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
            $baseType = strtolower(preg_replace('/[\s(].*$/s', '', $column['Type']));
            $columns[$column['Field']] = in_array($baseType, self::BINARY_TYPES, true);
        }
        $binary = array_values($columns);
        $prefix = 'INSERT INTO '.$this->id($table).' ('.implode(', ', array_map($this->id(...), array_keys($columns))).') VALUES ';

        $statement = $pdo->prepare('SELECT * FROM '.$this->id($table), [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false]);
        $statement->execute();

        $count = 0;
        $batch = [];
        $bytes = 0;
        try {
            while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                $values = [];
                foreach ($row as $i => $value) {
                    $values[] = match (true) {
                        $value === null => 'NULL',
                        $binary[$i] => $value === '' ? "''" : '0x'.bin2hex((string) $value),
                        is_int($value) => (string) $value,
                        default => $pdo->quote((string) $value),
                    };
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
            $statement->closeCursor();
        }

        if ($batch !== []) {
            $this->put($fp, $prefix.implode(",\n", $batch).";\n");
        }
        if ($count > 0) {
            $this->put($fp, "\n");
        }

        return $count;
    }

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
