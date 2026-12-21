<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Backup\DatabaseDumper;
use App\Services\Backup\SqlStatementReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The restore side runs on a separate connection (`restore_check`) and a scratch database that is created and
 * dropped here. No DDL ever runs on the default connection, which holds the RefreshDatabase transaction.
 */

/** The scratch database, named after this run's test database so parallel checkouts never share it. */
function restoreDb(): string
{
    return config('database.connections.mysql.database').'_restore';
}

beforeEach(function () {
    $this->gz = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-dump-'.Str::random(8).'.sql.gz';

    config(['database.connections.restore_check' => array_merge(config('database.connections.mysql'), ['database' => null])]);
    try {
        DB::connection('restore_check')->statement('DROP DATABASE IF EXISTS `'.restoreDb().'`');
        DB::connection('restore_check')->statement('CREATE DATABASE `'.restoreDb().'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    } catch (Throwable $e) {
        $this->markTestSkipped('The test MySQL user cannot CREATE DATABASE: '.$e->getMessage());
    }
    DB::purge('restore_check');
    config(['database.connections.restore_check.database' => restoreDb()]);
});

afterEach(function () {
    @unlink($this->gz);
    DB::purge('restore_check');
    config(['database.connections.restore_check.database' => null]);
    try {
        DB::connection('restore_check')->statement('DROP DATABASE IF EXISTS `'.restoreDb().'`');
    } finally {
        DB::purge('restore_check');
    }
});

function gzText(string $path): string
{
    return (string) gzdecode((string) file_get_contents($path));
}

it('dumps the test database and restores it byte-identical into a scratch database', function () {
    $tricky = "O'Brien \\ \"Back\"\n; DROP";
    $hindi = 'आशा वर्मा 😀';
    $a = User::factory()->create(['name' => $tricky]);
    $b = User::factory()->create(['name' => $hindi]);
    DB::table('settings')->insert(['key' => 'backup_test', 'value' => json_encode(['a', "b'c", 1, null, ['x' => 'é']])]);
    AuditLog::query()->forceCreate(['action' => 'backup.test', 'details' => null]);
    DB::table('sessions')->insert(['id' => 'sess-backup-test', 'payload' => 'x', 'last_activity' => time()]);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 1, 'created_at' => 1]);

    $result = app(DatabaseDumper::class)->dump($this->gz);

    $sql = gzText($this->gz);
    expect($sql)->toContain('CREATE TABLE `users`')
        ->toContain('CREATE TABLE `sessions`')
        ->toContain('SET FOREIGN_KEY_CHECKS=0;')
        ->not->toContain('INSERT INTO `sessions`')
        ->toContain('INSERT INTO `jobs`');
    expect(file_exists($this->gz.'.part'))->toBeFalse();

    $restore = DB::connection('restore_check');
    foreach (SqlStatementReader::fromGzip($this->gz) as $statement) {
        $restore->getPdo()->exec($statement);
    }
    DB::purge('restore_check'); // the dump set this session's time zone and sql_mode; read back like the app does
    $restore = DB::connection('restore_check');

    $tables = fn ($c) => collect($c->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
        ->map(fn ($r) => array_values((array) $r)[0])->sort()->values()->all();
    expect($tables($restore))->toBe($tables(DB::connection()));
    expect($result['tables'])->toBe(count($tables(DB::connection())));

    foreach ($tables(DB::connection()) as $table) {
        $expected = in_array($table, config('backup.skip_data'), true) ? 0 : DB::table($table)->count();
        expect($restore->table($table)->count())->toBe($expected, "row count of {$table}");
    }

    expect($restore->table('users')->where('id', $a->id)->value('name'))->toBe($tricky)
        ->and($restore->table('users')->where('id', $b->id)->value('name'))->toBe($hindi)
        ->and(json_decode($restore->table('settings')->where('key', 'backup_test')->value('value'), true))
        ->toBe(['a', "b'c", 1, null, ['x' => 'é']])
        ->and($restore->table('audit_logs')->where('action', 'backup.test')->value('details'))->toBeNull();
    expect((string) $restore->table('users')->where('id', $a->id)->value('created_at'))
        ->toBe((string) DB::table('users')->where('id', $a->id)->value('created_at'));
});

it('round-trips binary values and restores mutated rows with lms:restore', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `bin_check` (`id` INT PRIMARY KEY, `label` VARCHAR(100) NULL, `raw` VARBINARY(64) NULL, `blob_col` BLOB NULL)');
    $bytes = "\x00\x01\xFF'\"\\;\n\x7F";
    $scratch->table('bin_check')->insert([
        ['id' => 1, 'label' => "it's", 'raw' => $bytes, 'blob_col' => random_bytes(300)],
        ['id' => 2, 'label' => null, 'raw' => '', 'blob_col' => null],
        ['id' => 3, 'label' => 'नमस्ते', 'raw' => null, 'blob_col' => ''],
    ]);
    $before = $scratch->table('bin_check')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    app(DatabaseDumper::class)->dump($this->gz, 'restore_check');
    expect(gzText($this->gz))->toContain('0x'.bin2hex($bytes));

    $scratch->table('bin_check')->where('id', 1)->update(['label' => 'changed', 'raw' => 'x']);
    $scratch->table('bin_check')->where('id', 3)->delete();

    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--database' => 'restore_check'])
        ->expectsOutputToContain('Restored')
        ->assertSuccessful();

    $after = DB::connection('restore_check')->table('bin_check')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    expect($after)->toBe($before);
});

it('refuses to restore without --force', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `keep_me` (`id` INT PRIMARY KEY)');
    $scratch->table('keep_me')->insert(['id' => 1]);
    app(DatabaseDumper::class)->dump($this->gz, 'restore_check');
    $scratch->table('keep_me')->insert(['id' => 2]);

    $this->artisan('lms:restore', ['file' => $this->gz, '--database' => 'restore_check'])
        ->expectsOutputToContain('lms:backup --db-only')
        ->expectsOutputToContain('Re-run with --force')
        ->assertFailed();

    expect(DB::connection('restore_check')->table('keep_me')->count())->toBe(2);
});

it('asks before restoring in production and stops on no', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `keep_me` (`id` INT PRIMARY KEY)');
    app(DatabaseDumper::class)->dump($this->gz, 'restore_check');
    $scratch->table('keep_me')->insert(['id' => 2]);
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--database' => 'restore_check'])
        ->expectsConfirmation('This is production. Replace the tables in "'.restoreDb().'" with '.basename($this->gz).'?', 'no')
        ->assertFailed();
    expect(DB::connection('restore_check')->table('keep_me')->count())->toBe(1);

    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--no-interaction' => true, '--database' => 'restore_check'])
        ->assertSuccessful();
    expect(DB::connection('restore_check')->table('keep_me')->count())->toBe(0);
});

it('rejects a file that is not a .sql.gz backup', function () {
    $this->artisan('lms:restore', ['file' => __FILE__, '--force' => true, '--database' => 'restore_check'])
        ->assertFailed();
});

it('streams rows unbuffered inside its own consistent snapshot, then resets the connection settings', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `stream_check` (`id` INT PRIMARY KEY)');
    $scratch->table('stream_check')->insert([['id' => 1], ['id' => 2]]);

    $dumper = new class extends DatabaseDumper
    {
        public array $seen = [];

        protected function streaming(PDO $pdo): void
        {
            $secondQuery = 'ran';
            try {
                $pdo->query('SELECT 1');
            } catch (PDOException) {
                $secondQuery = 'refused';
            }
            $this->seen = [
                'buffered' => $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY),
                'in_transaction' => $pdo->inTransaction(),
                'second_query' => $secondQuery,
            ];
        }
    };
    $dumper->dump($this->gz, 'restore_check');

    expect($dumper->seen)->toBe(['buffered' => false, 'in_transaction' => true, 'second_query' => 'refused']);
    $pdo = DB::connection('restore_check')->getPdo();
    expect($pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY))->toBeTrue()
        ->and($pdo->inTransaction())->toBeFalse();
});

it('leaves a caller transaction open', function () {
    app(DatabaseDumper::class)->dump($this->gz);

    expect(DB::transactionLevel())->toBe(1)
        ->and(DB::connection()->getPdo()->inTransaction())->toBeTrue();
});

it('round-trips emoji, exact doubles, BIT, generated columns and a row larger than one batch', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `types_check` (
        `id` INT PRIMARY KEY,
        `d` DOUBLE NULL,
        `f` FLOAT NULL,
        `b` BIT(8) NULL,
        `twice` DOUBLE AS (`d` * 2) STORED,
        `big` MEDIUMTEXT NULL
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $big = str_repeat('é😀', 200_000); // 1.2 MB, more than one INSERT batch on its own
    $scratch->insert('INSERT INTO `types_check` (`id`, `d`, `f`, `b`, `big`) VALUES (?, 0.30000000000000004, 0.1, b\'10100101\', ?)', [1, $big]);
    $scratch->insert('INSERT INTO `types_check` (`id`, `d`, `f`, `b`, `big`) VALUES (?, 0.3333333333333333, -1.5e-7, b\'00000001\', ?)', [2, 'Hi 😀']);
    $scratch->insert('INSERT INTO `types_check` (`id`, `d`, `f`, `b`, `big`) VALUES (?, NULL, NULL, NULL, NULL)', [3]);
    $snapshot = fn () => DB::connection('restore_check')
        ->select('SELECT `id`, `d`, `f`, HEX(`b`) AS `b`, `twice`, `big` FROM `types_check` ORDER BY `id`');
    $before = array_map(fn ($r) => (array) $r, $snapshot());

    app(DatabaseDumper::class)->dump($this->gz, 'restore_check');

    $sql = gzText($this->gz);
    expect(substr_count($sql, 'INSERT INTO `types_check`'))->toBeGreaterThanOrEqual(2)
        ->and($sql)->not->toContain('`twice`)');

    DB::connection('restore_check')->table('types_check')->delete();
    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--database' => 'restore_check'])
        ->assertSuccessful();

    $after = array_map(fn ($r) => (array) $r, $snapshot());
    expect($after)->toBe($before)
        ->and($after[0]['d'])->toBe(0.1 + 0.2)
        ->and($after[0]['b'])->toBe('A5')
        ->and($after[0]['big'])->toBe($big);
});

it('refuses to dump while NO_BACKSLASH_ESCAPES is on', function () {
    DB::connection('restore_check')->statement("SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES'");

    expect(fn () => app(DatabaseDumper::class)->dump($this->gz, 'restore_check'))
        ->toThrow(RuntimeException::class, 'NO_BACKSLASH_ESCAPES');
    expect(file_exists($this->gz))->toBeFalse()
        ->and(file_exists($this->gz.'.part'))->toBeFalse();
});

it('reports a failed restore statement without echoing row data', function () {
    $fp = gzopen($this->gz, 'wb');
    gzwrite($fp, "CREATE TABLE `dup_check` (`id` INT PRIMARY KEY, `v` VARCHAR(50));\n"
        ."INSERT INTO `dup_check` VALUES (1,'top-secret-row');\n"
        ."INSERT INTO `dup_check` VALUES (1,'top-secret-row');\n");
    gzclose($fp);

    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--database' => 'restore_check'])
        ->expectsOutputToContain('lms:backup --db-only')
        ->expectsOutputToContain('Restore stopped at statement 3: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry … (code 1062)')
        ->doesntExpectOutputToContain('top-secret-row')
        ->assertFailed();
});

it('keeps columns whose default is an expression (useCurrent), like audit_logs.created_at', function () {
    $yearAgo = now()->subYear()->startOfSecond()->format('Y-m-d H:i:s');
    DB::table('audit_logs')->insert(['action' => 'backup.old', 'created_at' => $yearAgo]);
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'x', 'failed_at' => $yearAgo,
    ]);

    app(DatabaseDumper::class)->dump($this->gz);
    expect(gzText($this->gz))->toContain('INSERT INTO `audit_logs` (`id`, `user_id`, `action`, `subject_type`, `subject_id`, `details`, `ip`, `created_at`)');

    $restore = DB::connection('restore_check');
    foreach (SqlStatementReader::fromGzip($this->gz) as $statement) {
        $restore->getPdo()->exec($statement);
    }
    DB::purge('restore_check');
    $restore = DB::connection('restore_check');

    expect((string) $restore->table('audit_logs')->where('action', 'backup.old')->value('created_at'))->toBe($yearAgo)
        ->and((string) $restore->table('failed_jobs')->value('failed_at'))->toBe($yearAgo);
});

it('drops tables that are not in the dump with --drop-others', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `kept_parent` (`id` INT PRIMARY KEY)');
    $scratch->table('kept_parent')->insert(['id' => 1]);
    app(DatabaseDumper::class)->dump($this->gz, 'restore_check');
    // Added after the backup; the child references a dumped table, so dropping it needs FK checks off.
    $scratch->statement('CREATE TABLE `extra_child` (`id` INT PRIMARY KEY, `parent_id` INT, FOREIGN KEY (`parent_id`) REFERENCES `kept_parent` (`id`))');
    $scratch->statement('CREATE TABLE `extra_two` (`id` INT PRIMARY KEY)');
    $tables = fn () => collect(DB::connection('restore_check')->select('SHOW FULL TABLES'))
        ->map(fn ($row) => array_values((array) $row)[0])->sort()->values()->all();

    $this->artisan('lms:restore', ['file' => $this->gz, '--drop-others' => true, '--database' => 'restore_check'])
        ->expectsOutputToContain('Re-run with --force')
        ->assertFailed();
    expect($tables())->toBe(['extra_child', 'extra_two', 'kept_parent']);

    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--drop-others' => true, '--database' => 'restore_check'])
        ->expectsOutputToContain('Dropping 2 tables that are not in the backup: extra_child, extra_two')
        ->assertSuccessful();

    expect($tables())->toBe(['kept_parent'])
        ->and(DB::connection('restore_check')->table('kept_parent')->count())->toBe(1);
});

it('warns about tables that are not in the dump and leaves them without --drop-others', function () {
    $scratch = DB::connection('restore_check');
    $scratch->statement('CREATE TABLE `kept_parent` (`id` INT PRIMARY KEY)');
    app(DatabaseDumper::class)->dump($this->gz, 'restore_check');
    $scratch->statement('CREATE TABLE `extra_two` (`id` INT PRIMARY KEY)');

    $this->artisan('lms:restore', ['file' => $this->gz, '--force' => true, '--database' => 'restore_check'])
        ->expectsOutputToContain('1 table is not in the backup and will remain: extra_two (add --drop-others to drop them).')
        ->assertSuccessful();

    expect(DB::connection('restore_check')->select("SHOW TABLES LIKE 'extra_two'"))->toHaveCount(1);
});
