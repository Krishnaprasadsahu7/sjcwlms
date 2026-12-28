<?php

namespace App\Support\Health;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The readiness checks behind `php artisan lms:doctor` (CLI) and the System health card (web).
 *
 * Each check runs in its own try/catch: an exception becomes a `fail` naming only the exception class,
 * never its message, which could hold a DSN. Details never hold a secret ("set" / "missing" only).
 */
class HealthCheck
{
    /** Set by the database check; the queue checks are skipped when the database is unreachable. */
    private bool $databaseUp = false;

    /** @var Closure(): bool */
    private readonly Closure $procOpen;

    /** @var Closure(string): bool */
    private readonly Closure $extensionLoaded;

    /**
     * @param  (Closure(): bool)|null  $procOpen  whether proc_open can be called (tests pass their own)
     * @param  (Closure(string): bool)|null  $extensionLoaded  extension_loaded() (tests pass their own)
     */
    public function __construct(
        private readonly SchedulerHeartbeat $heartbeat,
        ?Closure $procOpen = null,
        ?Closure $extensionLoaded = null,
    ) {
        $this->procOpen = $procOpen ?? self::procOpenAvailable(...);
        $this->extensionLoaded = $extensionLoaded ?? extension_loaded(...);
    }

    /** proc_open exists and is not listed in disable_functions (shared hosts often disable it). */
    public static function procOpenAvailable(): bool
    {
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));

        return function_exists('proc_open') && ! in_array('proc_open', $disabled, true);
    }

    /**
     * @param  'cli'|'web'  $sapi
     * @return list<CheckResult>
     */
    public function run(string $sapi = 'cli'): array
    {
        $this->databaseUp = false;

        $checks = [
            'php_version' => ['PHP version', fn () => $this->phpVersion()],
            'extensions' => ['PHP extensions', fn () => $this->extensions()],
            'proc_open' => ['proc_open', fn () => $this->procOpenCheck()],
            'memory_limit' => ['Memory limit', fn () => $this->iniMinimum('memory_limit', Requirements::MEMORY_MIN)],
            'upload_max_filesize' => ['Largest upload', fn () => $this->iniMinimum('upload_max_filesize', Requirements::UPLOAD_MIN)],
            'post_max_size' => ['Largest form post', fn () => $this->iniMinimum('post_max_size', Requirements::POST_MIN)],
            'max_execution_time' => ['Time limit', fn () => $this->executionTime($sapi)],
            'writable' => ['Writable folders', fn () => $this->writable()],
            'app_key' => ['APP_KEY', fn () => $this->appKey()],
            'app_debug' => ['Debug mode', fn () => $this->appDebug()],
            'app_env' => ['Environment', fn () => $this->appEnv()],
            'app_url' => ['APP_URL', fn () => $this->appUrl()],
            'timezone' => ['Timezones', fn () => $this->timezone()],
            'database' => ['Database', fn () => $this->database()],
            'migrations' => ['Migrations', fn () => $this->migrations()],
            'mail' => ['Email', fn () => $this->mail()],
            'session_cookie' => ['Session cookie', fn () => $this->sessionCookie()],
            'scheduler' => ['Scheduler (cron)', fn () => $this->scheduler()],
            'queue' => ['Email queue', fn () => $this->queue()],
            'failed_jobs' => ['Failed emails', fn () => $this->failedJobs()],
            'backup' => ['Backups', fn () => $this->backup()],
            'release' => ['Release', fn () => $this->release()],
            'proxies' => ['Trusted proxies', fn () => $this->proxies()],
            'outbound_https' => ['Outbound HTTPS', fn () => $this->outboundHttps($sapi)],
        ];

        $results = [];
        foreach ($checks as $key => [$label, $check]) {
            try {
                [$status, $detail, $fix] = $check() + [2 => null];
            } catch (Throwable $e) {
                [$status, $detail, $fix] = [CheckResult::FAIL, 'check failed: '.class_basename($e), null];
            }
            $results[] = new CheckResult($key, $label, $status, $detail, $fix);
        }

        return $results;
    }

    /** @param  list<CheckResult>  $results */
    public static function hasFailures(array $results): bool
    {
        return collect($results)->contains(fn (CheckResult $r) => $r->status === CheckResult::FAIL);
    }

    /** @param  list<CheckResult>  $results */
    public static function hasWarnings(array $results): bool
    {
        return collect($results)->contains(fn (CheckResult $r) => $r->status === CheckResult::WARN);
    }

    private function production(): bool
    {
        return app()->environment('production');
    }

    /** @return array{0: string, 1: string, 2?: string|null} */
    private function phpVersion(): array
    {
        return version_compare(PHP_VERSION, Requirements::PHP_MIN, '>=')
            ? [CheckResult::OK, PHP_VERSION]
            : [CheckResult::FAIL, PHP_VERSION, 'Switch the site to PHP '.Requirements::PHP_MIN.' or newer.'];
    }

    private function extensions(): array
    {
        $loaded = $this->extensionLoaded;
        $missing = array_values(array_filter(Requirements::EXTENSIONS, fn (string $e) => ! $loaded($e)));
        $optional = array_values(array_filter(Requirements::OPTIONAL_EXTENSIONS, fn (string $e) => ! $loaded($e)));

        if ($missing !== []) {
            $detail = 'missing: '.implode(', ', $missing).($optional !== [] ? '; optional missing: '.implode(', ', $optional) : '');

            return [CheckResult::FAIL, $detail, 'Turn on '.implode(', ', $missing).' in the PHP settings of the hosting panel.'];
        }
        if ($optional !== []) {
            return [CheckResult::WARN, 'all required loaded; optional missing: '.implode(', ', $optional), 'Turn on '.implode(', ', $optional).' in the PHP settings if the host offers it.'];
        }

        return [CheckResult::OK, 'all loaded'];
    }

    private function procOpenCheck(): array
    {
        if (($this->procOpen)()) {
            return [CheckResult::OK, 'available'];
        }

        return [
            $this->production() ? CheckResult::FAIL : CheckResult::WARN,
            'disabled',
            'Ask the host to allow proc_open (the Laravel scheduler needs it).',
        ];
    }

    private function iniMinimum(string $setting, string $minimum): array
    {
        $value = (string) ini_get($setting);
        $shown = $value === '-1' ? 'unlimited' : $value;

        return Requirements::bytes($value) >= Requirements::bytes($minimum)
            ? [CheckResult::OK, $shown]
            : [CheckResult::FAIL, $shown.' (needs '.$minimum.')', "Set {$setting} to {$minimum} or more in the PHP settings."];
    }

    private function executionTime(string $sapi): array
    {
        $seconds = (int) ini_get('max_execution_time');
        $shown = $seconds === 0 ? 'unlimited' : $seconds.' seconds';

        if ($sapi !== 'web') {
            return [CheckResult::INFO, $shown];
        }

        return $seconds === 0 || $seconds >= Requirements::EXECUTION_MIN_SECONDS
            ? [CheckResult::OK, $shown]
            : [CheckResult::WARN, $shown, 'Set max_execution_time to '.Requirements::EXECUTION_MIN_SECONDS.' or more in the PHP settings.'];
    }

    private function writable(): array
    {
        $folders = [
            'storage/app', 'storage/app/private', 'storage/app/public', 'storage/framework/cache',
            'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache',
        ];

        $failing = array_values(array_filter($folders, fn (string $folder) => ! $this->canWrite(base_path($folder))));

        return $failing === []
            ? [CheckResult::OK, count($folders).' folders writable']
            : [CheckResult::FAIL, 'not writable: '.implode(', ', $failing), 'Let the web server and cron user write to these folders (permissions 775).'];
    }

    private function canWrite(string $dir): bool
    {
        if (! is_dir($dir) || ! is_writable($dir)) {
            return false;
        }

        $probe = $dir.DIRECTORY_SEPARATOR.'.lms-doctor-'.bin2hex(random_bytes(4));
        if (@file_put_contents($probe, 'ok') === false) {
            return false;
        }

        return @unlink($probe);
    }

    private function appKey(): array
    {
        return filled(config('app.key'))
            ? [CheckResult::OK, 'set']
            : [CheckResult::FAIL, 'missing', 'Run php artisan key:generate --force once, then keep the key in .env.'];
    }

    private function appDebug(): array
    {
        $on = (bool) config('app.debug');

        if ($on && $this->production()) {
            return [CheckResult::FAIL, 'on', 'Set APP_DEBUG=false in .env: debug pages show internal details.'];
        }

        return [CheckResult::INFO, $on ? 'on' : 'off'];
    }

    private function appEnv(): array
    {
        $env = (string) app()->environment();

        return $env === 'production'
            ? [CheckResult::OK, $env]
            : [CheckResult::WARN, $env, 'Set APP_ENV=production in .env on the live server.'];
    }

    private function appUrl(): array
    {
        // Never show user:password@ from the URL.
        $url = (string) preg_replace('#^([a-z][a-z0-9+.-]*://)[^/@?\#]*@#i', '$1', (string) config('app.url'));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $problem = match (true) {
            ! str_starts_with(strtolower($url), 'https://') => 'not https',
            in_array($host, ['localhost', '127.0.0.1', ''], true) || str_ends_with($host, '.test') => 'not a public address',
            default => null,
        };

        if ($problem === null) {
            return [CheckResult::OK, $url];
        }

        return [
            $this->production() ? CheckResult::FAIL : CheckResult::WARN,
            $url.' ('.$problem.')',
            'Set APP_URL in .env to the public https address of the site, including any subfolder.',
        ];
    }

    private function timezone(): array
    {
        $fix = "Keep 'timezone' => 'UTC' in config/app.php; set local times with SCHEDULE_TIMEZONE and CERTIFICATE_TIMEZONE (for example Asia/Kolkata).";
        $app = (string) config('app.timezone');
        $schedule = (string) config('lms.schedule_timezone');
        $certificates = (string) config('certificates.timezone');

        if ($app !== 'UTC') {
            return [CheckResult::FAIL, "app timezone is {$app}, must be UTC (stored times are UTC)", $fix];
        }

        $valid = DateTimeZone::listIdentifiers();
        foreach (['SCHEDULE_TIMEZONE' => $schedule, 'CERTIFICATE_TIMEZONE' => $certificates] as $name => $zone) {
            if (! in_array($zone, $valid, true)) {
                return [CheckResult::FAIL, "{$name} \"{$zone}\" is not a valid timezone", $fix];
            }
        }

        return [CheckResult::OK, "UTC stored; schedule {$schedule}, certificates {$certificates}"];
    }

    private function database(): array
    {
        try {
            $connection = DB::connection();
            $connection->select('select 1');
            $version = $connection->getServerVersion();
        } catch (Throwable $e) {
            return [CheckResult::FAIL, 'cannot connect ('.class_basename($e).')', 'Check DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env.'];
        }

        $this->databaseUp = true;

        return [CheckResult::OK, 'connected ('.$connection->getDriverName().' '.$version.')'];
    }

    private function migrations(): array
    {
        $fix = 'Run php artisan migrate --force (take a backup first).';
        if (! $this->databaseUp) {
            return [CheckResult::FAIL, 'not checked: no database connection', null];
        }

        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return [CheckResult::FAIL, 'migrations table missing', $fix];
        }

        $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
        $pending = array_diff(array_keys($files), $migrator->getRepository()->getRan());

        return $pending === []
            ? [CheckResult::OK, count($files).' run, none pending']
            : [CheckResult::FAIL, count($pending).' pending', $fix];
    }

    private function mail(): array
    {
        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');
        $detail = $mailer.', from '.($from === '' ? '(none)' : $from);

        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->production()
                ? [CheckResult::FAIL, $detail.' (emails are not sent)', 'Set MAIL_MAILER=smtp and the MAIL_* settings in .env.']
                : [CheckResult::INFO, $detail.' (emails are not sent)'];
        }

        if ($from === '' || $from === 'hello@example.com') {
            return [CheckResult::WARN, $detail, 'Set MAIL_FROM_ADDRESS in .env to the college address emails come from.'];
        }

        return [CheckResult::OK, $detail];
    }

    private function sessionCookie(): array
    {
        $https = str_starts_with(strtolower((string) config('app.url')), 'https://');
        $secure = (bool) config('session.secure');

        if (! $https) {
            return [CheckResult::INFO, $secure ? 'secure only' : 'sent over http too (site is not https)'];
        }

        return $secure
            ? [CheckResult::OK, 'secure only']
            : [CheckResult::WARN, 'sent over http too', 'Remove SESSION_SECURE_COOKIE=false from .env (or set it to true).'];
    }

    private function scheduler(): array
    {
        $fix = 'Add one cron job, every minute: * * * * * '.$this->phpBinary().' '.base_path('artisan').' schedule:run >> /dev/null 2>&1';
        $last = $this->heartbeat->last();
        $bad = $this->production() ? CheckResult::FAIL : CheckResult::WARN;

        if ($last === null) {
            return [$bad, 'never ran', $fix];
        }

        $age = CarbonImmutable::now()->getTimestamp() - $last->getTimestamp();
        if ($age < -Requirements::HEARTBEAT_MAX_FUTURE_SECONDS) {
            return [CheckResult::WARN, 'last run is stamped '.intdiv(-$age, 60).' minutes in the future: check the server clock', 'Check the server clock and time zone (the heartbeat is written in UTC).'];
        }
        $age = max(0, $age);
        $detail = 'last ran '.$this->ago($age);

        return $age > Requirements::HEARTBEAT_MAX_AGE_SECONDS ? [$bad, $detail, $fix] : [CheckResult::OK, $detail];
    }

    private function queue(): array
    {
        if (! $this->databaseUp) {
            return [CheckResult::INFO, 'not checked: no database connection'];
        }

        $waiting = DB::table('jobs')
            ->where('available_at', '<', CarbonImmutable::now()->getTimestamp() - Requirements::JOB_MAX_WAIT_SECONDS)
            ->count();

        return $waiting === 0
            ? [CheckResult::OK, 'nothing waiting long']
            : [CheckResult::WARN, $waiting.' '.Str::plural('email', $waiting).' waiting over 15 minutes: emails are waiting — is cron running?', 'Check the cron job that runs schedule:run every minute.'];
    }

    private function failedJobs(): array
    {
        if (! $this->databaseUp) {
            return [CheckResult::INFO, 'not checked: no database connection'];
        }

        $failed = DB::table('failed_jobs')->count();

        return $failed === 0
            ? [CheckResult::OK, 'none']
            : [CheckResult::WARN, $failed.' failed', 'Fix the mail settings, then Settings → Email → Retry failed emails.'];
    }

    private function backup(): array
    {
        // config/backup.php (BACKUP_PATH) comes with lms:backup; fall back to its default folder without it.
        $path = (string) (config('backup.path') ?: storage_path('app/backups'));

        $fix = 'php artisan lms:backup — and copy backups off this server regularly.';
        $files = is_dir($path) ? (glob(rtrim($path, '\\/').DIRECTORY_SEPARATOR.'lms-backup-*-db.sql.gz') ?: []) : [];
        if ($files === []) {
            return [CheckResult::WARN, 'backups not set up (no database backup found)', $fix];
        }

        $times = array_filter(array_map(fn (string $f) => @filemtime($f), $files), fn ($t) => $t !== false);
        if ($times === []) {
            return [CheckResult::WARN, 'backups not readable', $fix];
        }
        $newest = (int) max($times);
        $when = CarbonImmutable::createFromTimestamp($newest)->setTimezone((string) config('lms.schedule_timezone'))->format('j M Y, H:i');
        $age = CarbonImmutable::now()->getTimestamp() - $newest;

        return $age > Requirements::BACKUP_MAX_AGE_HOURS * 3600
            ? [CheckResult::WARN, 'newest database backup '.$when.' (older than '.Requirements::BACKUP_MAX_AGE_HOURS.' hours)', $fix]
            : [CheckResult::OK, 'newest database backup '.$when];
    }

    private function release(): array
    {
        $file = base_path('VERSION');
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return [CheckResult::INFO, $version !== '' ? $version : 'development checkout'];
    }

    private function proxies(): array
    {
        $proxies = config('lms.trusted_proxies');

        return [CheckResult::INFO, match (true) {
            $proxies === '*' => 'trusting all (*)',
            is_array($proxies) && $proxies !== [] => 'trusting '.count($proxies).' '.Str::plural('address', count($proxies)),
            default => 'trusting none',
        }];
    }

    /** Adding a YouTube link needs HTTPS out; a PHP without a CA bundle fails it (cURL error 60). */
    private function outboundHttps(string $sapi): array
    {
        // The settings page must not wait on YouTube at every load; lms:doctor always checks live.
        return $sapi === 'web'
            ? Cache::remember('health.outbound_https', now()->addMinutes(10), fn () => $this->probeHttps(3))
            : $this->probeHttps(5);
    }

    private function probeHttps(int $timeout): array
    {
        try {
            // Any answer, whatever its status, proves the connection and the certificate work.
            Http::timeout($timeout)->withoutRedirecting()->head('https://www.youtube.com/');
        } catch (ConnectionException $e) {
            if (Str::contains($e->getMessage(), ['certificate', 'SSL', 'cURL error 60:', 'cURL error 77:'], ignoreCase: true)) {
                return [
                    $this->production() ? CheckResult::FAIL : CheckResult::WARN,
                    'certificate check failed',
                    'PHP cannot check website certificates. Set curl.cainfo and openssl.cafile in php.ini to a CA bundle (cacert.pem).',
                ];
            }

            return [
                CheckResult::WARN,
                'The server cannot reach YouTube; new video links cannot be checked.',
                'Ask your host to allow outbound HTTPS (port 443) from the server.',
            ];
        }

        return [CheckResult::OK, 'connected to www.youtube.com'];
    }

    private function ago(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => $seconds.' seconds ago',
            $seconds < 7200 => intdiv($seconds, 60).' minutes ago',
            $seconds < 172800 => intdiv($seconds, 3600).' hours ago',
            default => intdiv($seconds, 86400).' days ago',
        };
    }

    /** The PHP to put in the cron line: this one on the command line, plain "php" for a web server's PHP. */
    private function phpBinary(): string
    {
        $binary = PHP_BINARY;

        return $binary === '' || preg_match('/fpm|cgi|httpd|apache|litespeed|lsphp/i', basename($binary)) ? 'php' : $binary;
    }
}
