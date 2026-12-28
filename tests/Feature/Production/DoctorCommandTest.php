<?php

use App\Support\Health\HealthCheck;
use App\Support\Health\Requirements;
use App\Support\Health\SchedulerHeartbeat;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Runs lms:doctor --json and returns [exit code, results keyed by check key, raw output]. */
function doctor(array $options = []): array
{
    $code = Artisan::call('lms:doctor', ['--json' => true] + $options);
    $output = Artisan::output();
    $results = collect(json_decode($output, true, flags: JSON_THROW_ON_ERROR))->keyBy('key')->all();

    return [$code, $results, $output];
}

beforeEach(function () {
    $this->tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-doctor-'.uniqid();
    File::ensureDirectoryExists($this->tmp);
    $this->beat = new SchedulerHeartbeat($this->tmp.DIRECTORY_SEPARATOR.'heartbeat');
    $this->app->instance(SchedulerHeartbeat::class, $this->beat);
    $this->beat->beat();
    config(['mail.default' => 'smtp']);
});

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
    File::deleteDirectory($this->tmp);
});

it('passes on a healthy test install', function () {
    [$code, $results] = doctor();

    expect($code)->toBe(0)
        ->and($results['php_version']['status'])->toBe('ok')
        ->and($results['database']['status'])->toBe('ok')
        ->and($results['migrations']['status'])->toBe('ok')
        ->and($results['scheduler']['status'])->toBe('ok')
        ->and($results['writable']['status'])->toBe('ok')
        ->and($results['app_key'])->toMatchArray(['status' => 'ok', 'detail' => 'set'])
        ->and($results['timezone']['status'])->toBe('ok');

    foreach (['php_version', 'extensions', 'proc_open', 'memory_limit', 'upload_max_filesize', 'post_max_size', 'max_execution_time',
        'writable', 'app_key', 'app_debug', 'app_env', 'app_url', 'timezone', 'database', 'migrations', 'mail',
        'session_cookie', 'scheduler', 'queue', 'failed_jobs', 'backup', 'release', 'proxies', 'outbound_https'] as $key) {
        expect($results)->toHaveKey($key);
    }
});

it('prints a table and a summary line', function () {
    $code = Artisan::call('lms:doctor');
    $output = Artisan::output();

    expect($code)->toBe(0)
        ->and($output)->toContain('Status')->toContain('Check')->toContain('Detail')
        ->toContain('php_version')->toMatch('/\d+ problems?, \d+ warnings?/');
});

it('fails in production with debug on, http url and log mailer', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true, 'app.url' => 'http://localhost', 'mail.default' => 'log']);

    [$code, $results] = doctor();

    expect($code)->toBe(1)
        ->and($results['app_debug']['status'])->toBe('fail')
        ->and($results['app_url']['status'])->toBe('fail')
        ->and($results['mail']['status'])->toBe('fail')
        ->and($results['app_env']['status'])->toBe('ok');

    Artisan::call('lms:doctor');
    expect(Artisan::output())->toMatch('/[1-9]\d* problems?/');
});

it('rejects test domains and plain http in production but only warns elsewhere', function () {
    config(['app.url' => 'https://lms.test']);
    expect(doctor()[1]['app_url']['status'])->toBe('warn');

    config(['app.url' => 'https://lms.college.edu']);
    expect(doctor()[1]['app_url']['status'])->toBe('ok');

    app()->detectEnvironment(fn () => 'production');
    config(['app.url' => 'https://lms.test']);
    expect(doctor()[1]['app_url']['status'])->toBe('fail');
    config(['app.url' => 'https://127.0.0.1']);
    expect(doctor()[1]['app_url']['status'])->toBe('fail');
});

it('fails when the scheduler is stale in production', function () {
    file_put_contents($this->beat->path(), now()->subMinutes(10)->utc()->toIso8601String());

    [$code, $results] = doctor();
    expect($code)->toBe(0)->and($results['scheduler']['status'])->toBe('warn');

    app()->detectEnvironment(fn () => 'production');
    [$code, $results] = doctor();
    expect($code)->toBe(1)
        ->and($results['scheduler']['status'])->toBe('fail')
        ->and($results['scheduler']['fix'])->toContain('schedule:run')->toContain(base_path('artisan'));
});

it('says the scheduler never ran when there is no heartbeat', function () {
    @unlink($this->beat->path());

    $result = doctor()[1]['scheduler'];
    expect($result['status'])->toBe('warn')->and($result['detail'])->toContain('never ran');
});

it('warns about failed and stuck jobs', function () {
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'x', 'failed_at' => now(),
    ]);
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
        'available_at' => now()->subMinutes(20)->getTimestamp(), 'created_at' => now()->subMinutes(20)->getTimestamp(),
    ]);

    [$code, $results] = doctor();
    expect($code)->toBe(0)
        ->and($results['failed_jobs']['status'])->toBe('warn')
        ->and($results['failed_jobs']['detail'])->toContain('1')
        ->and($results['failed_jobs']['fix'])->toContain('Retry failed emails')
        ->and($results['queue']['status'])->toBe('warn')
        ->and($results['queue']['detail'])->toContain('is cron running?');

    expect(doctor(['--strict' => true])[0])->toBe(1);
});

it('does not warn about a job that was only just queued', function () {
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
        'available_at' => now()->subMinute()->getTimestamp(), 'created_at' => now()->subMinute()->getTimestamp(),
    ]);

    expect(doctor()[1]['queue']['status'])->toBe('ok');
});

it('reports pending migrations', function () {
    $dir = $this->tmp.DIRECTORY_SEPARATOR.'migrations';
    File::ensureDirectoryExists($dir);
    file_put_contents($dir.DIRECTORY_SEPARATOR.'2099_01_01_000000_doctor_dummy.php',
        "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\n\nreturn new class extends Migration\n{\n    public function up(): void {}\n};\n");
    app('migrator')->path($dir);

    [$code, $results] = doctor();
    expect($code)->toBe(1)
        ->and($results['migrations']['status'])->toBe('fail')
        ->and($results['migrations']['detail'])->toContain('1 pending')
        ->and($results['migrations']['fix'])->toContain('php artisan migrate --force');
});

it('fails on a non-UTC app timezone or an unknown schedule timezone', function () {
    config(['lms.schedule_timezone' => 'Mars/Base']);
    expect(doctor()[1]['timezone']['status'])->toBe('fail');

    config(['lms.schedule_timezone' => 'Asia/Kolkata', 'certificates.timezone' => 'Nowhere']);
    expect(doctor()[1]['timezone']['status'])->toBe('fail');

    config(['certificates.timezone' => 'Asia/Kolkata', 'app.timezone' => 'Asia/Kolkata']);
    expect(doctor()[1]['timezone']['status'])->toBe('fail');
});

it('never prints secrets', function () {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'database.connections.mysql.password' => 'S3cret-DB-pass',
        'mail.mailers.smtp.password' => 'S3cret-mail',
        'services.youtube.key' => 'S3cret-youtube',
    ]);
    $secrets = [base64_encode(str_repeat('k', 32)), 'S3cret-DB-pass', 'S3cret-mail', 'S3cret-youtube'];

    [, $results, $json] = doctor();
    Artisan::call('lms:doctor');
    $table = Artisan::output();

    expect($results['app_key']['detail'])->toBe('set')
        ->and($table)->toContain('set');
    foreach ($secrets as $secret) {
        expect($json)->not->toContain($secret)->and($table)->not->toContain($secret);
    }
});

it('says when the app key is missing', function () {
    config(['app.key' => '']);

    [$code, $results] = doctor();
    expect($code)->toBe(1)->and($results['app_key'])->toMatchArray(['status' => 'fail', 'detail' => 'missing']);
});

it('survives a broken database', function () {
    $original = config('database.connections.mysql.database');
    config(['database.connections.mysql.database' => 'lms_missing_db']);
    DB::purge('mysql');

    try {
        [$code, $results, $json] = doctor();
    } finally {
        config(['database.connections.mysql.database' => $original]);
        DB::purge('mysql');
    }

    expect($code)->toBe(1)
        ->and($results['database']['status'])->toBe('fail')
        ->and($results['migrations']['status'])->toBe('fail')
        ->and($results['php_version']['status'])->toBe('ok')
        ->and($results)->toHaveKeys(['queue', 'failed_jobs', 'backup', 'release', 'proxies'])
        ->and($json)->not->toContain('lms_missing_db');
});

it('warns when the newest backup is old', function () {
    $dir = $this->tmp.DIRECTORY_SEPARATOR.'backups';

    config(['backup.path' => $dir]);
    $result = doctor()[1]['backup'];
    expect($result['status'])->toBe('warn')->and($result['detail'])->toContain('backups not set up');

    File::ensureDirectoryExists($dir);
    expect(doctor()[1]['backup']['status'])->toBe('warn');

    $old = $dir.DIRECTORY_SEPARATOR.'lms-backup-20261201-020000-db.sql.gz';
    file_put_contents($old, 'x');
    touch($old, time() - 30 * 3600);
    $result = doctor()[1]['backup'];
    expect($result['status'])->toBe('warn')->and($result['fix'])->toContain('php artisan lms:backup');

    $fresh = $dir.DIRECTORY_SEPARATOR.'lms-backup-20261221-020000-db.sql.gz';
    file_put_contents($fresh, 'x');
    file_put_contents($dir.DIRECTORY_SEPARATOR.'lms-backup-20261221-020000-files.zip', 'x');
    expect(doctor()[1]['backup']['status'])->toBe('ok');
});

it('looks in storage/app/backups when BACKUP_PATH is not configured', function () {
    // A temp storage folder, so the test never writes into the checkout's real storage/app/backups.
    $storage = $this->tmp.DIRECTORY_SEPARATOR.'storage';
    $real = storage_path('app/backups');
    $this->app->useStoragePath($storage);
    $dir = storage_path('app/backups');
    expect($dir)->not->toBe($real);
    File::ensureDirectoryExists($dir);
    file_put_contents($dir.DIRECTORY_SEPARATOR.'lms-backup-29991231-235959-db.sql.gz', 'x');

    config(['backup.path' => null]);
    expect(doctor()[1]['backup']['status'])->toBe('ok');
});

it('checks that proc_open is allowed: fails in production, warns elsewhere', function () {
    $this->app->instance(HealthCheck::class, new HealthCheck($this->beat, fn () => false));

    $result = doctor()[1]['proc_open'];
    expect($result['status'])->toBe('warn')
        ->and($result['fix'])->toBe('Ask the host to allow proc_open (the Laravel scheduler needs it).');

    app()->detectEnvironment(fn () => 'production');
    [$code, $results] = doctor();
    expect($code)->toBe(1)->and($results['proc_open']['status'])->toBe('fail');

    $this->app->instance(HealthCheck::class, new HealthCheck($this->beat, fn () => true));
    expect(doctor()[1]['proc_open'])->toMatchArray(['status' => 'ok', 'detail' => 'available']);
});

it('lists missing optional extensions apart from missing required ones', function () {
    $this->app->instance(HealthCheck::class, new HealthCheck($this->beat, null, fn (string $e) => ! in_array($e, ['gd', 'zip', 'intl'], true)));

    $result = doctor()[1]['extensions'];
    expect($result['status'])->toBe('fail')
        ->and($result['detail'])->toBe('missing: gd, zip; optional missing: intl')
        ->and($result['fix'])->toContain('gd, zip')->not->toContain('intl');

    $this->app->instance(HealthCheck::class, new HealthCheck($this->beat, null, fn (string $e) => $e !== 'intl'));
    expect(doctor()[1]['extensions'])->toMatchArray(['status' => 'warn', 'detail' => 'all required loaded; optional missing: intl']);
});

it('warns about a heartbeat stamped in the future', function () {
    file_put_contents($this->beat->path(), now()->addMinutes(10)->utc()->toIso8601String());
    app()->detectEnvironment(fn () => 'production');

    $result = doctor()[1]['scheduler'];
    expect($result['status'])->toBe('warn')->and($result['detail'])->toContain('check the server clock');

    file_put_contents($this->beat->path(), now()->addSeconds(Requirements::HEARTBEAT_MAX_FUTURE_SECONDS - 30)->utc()->toIso8601String());
    expect(doctor()[1]['scheduler']['status'])->toBe('ok');
});

it('never shows user info from APP_URL', function () {
    config(['app.url' => 'https://admin:S3cret-url-pass@lms.college.edu/portal']);

    [, $results, $json] = doctor();
    expect($results['app_url']['detail'])->toBe('https://lms.college.edu/portal')
        ->and($json)->not->toContain('S3cret-url-pass')->not->toContain('admin:');
});

it('still prints valid json when a detail holds invalid UTF-8', function () {
    config(['mail.from.address' => "college\xB1@example.edu"]);

    [$code, $results] = doctor();
    expect($results['mail']['detail'])->toContain("\u{FFFD}");
});

it('shows the release and proxy trust as info', function () {
    config(['lms.trusted_proxies' => null]);
    expect(doctor()[1]['proxies'])->toMatchArray(['status' => 'info', 'detail' => 'trusting none']);

    config(['lms.trusted_proxies' => '*']);
    expect(doctor()[1]['proxies']['detail'])->toBe('trusting all (*)');

    config(['lms.trusted_proxies' => ['10.0.0.1', '10.0.0.2']]);
    expect(doctor()[1]['proxies']['detail'])->toBe('trusting 2 addresses');

    $release = doctor()[1]['release'];
    expect($release['status'])->toBe('info')
        ->and($release['detail'])->toBe(is_file(base_path('VERSION')) ? trim(file_get_contents(base_path('VERSION'))) : 'development checkout');
});

it('passes the outbound HTTPS check on any HTTP answer', function (int $status) {
    fakeOutboundHttps(Http::response('', $status));

    expect(doctor()[1]['outbound_https'])->toMatchArray(['status' => 'ok', 'label' => 'Outbound HTTPS']);
    Http::assertSent(fn ($request) => $request->method() === 'HEAD' && $request->url() === 'https://www.youtube.com/');
})->with([200, 429, 503]);

it('reports a certificate problem: fails in production, warns elsewhere', function (string $error) {
    fakeOutboundHttps(Http::failedConnection($error));
    $fix = 'PHP cannot check website certificates. Set curl.cainfo and openssl.cafile in php.ini to a CA bundle (cacert.pem).';

    [$code, $results] = doctor();
    expect($code)->toBe(0)->and($results['outbound_https'])->toMatchArray(['status' => 'warn', 'fix' => $fix]);

    app()->detectEnvironment(fn () => 'production');
    [$code, $results] = doctor();
    expect($code)->toBe(1)->and($results['outbound_https'])->toMatchArray(['status' => 'fail', 'fix' => $fix]);
})->with([
    'no CA bundle' => 'cURL error 60: SSL certificate problem: unable to get local issuer certificate',
    'bad CA path' => 'cURL error 77: error setting certificate verify locations',
    'ssl handshake' => 'cURL error 35: SSL connect error',
    'unusable CA file' => 'cURL error 77: error adding trust anchors from file: C:/php/cacert.pem',
]);

it('only warns when YouTube cannot be reached, in production too', function () {
    fakeOutboundHttps(Http::failedConnection('cURL error 28: Operation timed out after 5000 milliseconds for https://www.youtube.com/'));
    app()->detectEnvironment(fn () => 'production');

    expect(doctor()[1]['outbound_https'])->toMatchArray([
        'status' => 'warn',
        'detail' => 'The server cannot reach YouTube; new video links cannot be checked.',
        'fix' => 'Ask your host to allow outbound HTTPS (port 443) from the server.',
    ]);
});

it('makes one request and counts a redirect as an answer', function () {
    fakeOutboundHttps(Http::response('', 302, ['Location' => 'https://consent.youtube.com/']));

    expect(doctor()[1]['outbound_https']['status'])->toBe('ok');
    Http::assertSentCount(1);
});

it('caches the answer for the web for 10 minutes, and always checks live on the command line', function () {
    $timeouts = [];
    fakeOutboundHttps(function ($request, array $options) use (&$timeouts) {
        $timeouts[] = $options['timeout'];

        return Http::response();
    });
    $health = app(HealthCheck::class);
    $web = fn () => collect($health->run('web'))->firstWhere('key', 'outbound_https');

    expect($web()->status)->toBe('ok')->and($web()->status)->toBe('ok');
    Http::assertSentCount(1);

    $health->run('cli');
    $health->run('cli');
    Http::assertSentCount(3);

    $this->travel(9)->minutes();
    $web();
    Http::assertSentCount(3);

    $this->travel(2)->minutes();
    $web();
    Http::assertSentCount(4);
    expect($timeouts)->toBe([3, 5, 5, 3]);
});
