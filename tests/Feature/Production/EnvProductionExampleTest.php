<?php

/** @return list<string> the lines of .env.production.example */
function productionEnvLines(): array
{
    return preg_split('/\R/', (string) file_get_contents(base_path('.env.production.example')));
}

/** @return array<string, string> KEY => raw value */
function productionEnvValues(): array
{
    $values = [];
    foreach (productionEnvLines() as $line) {
        if (preg_match('/^([A-Z][A-Z0-9_]*)=(.*)$/', trim($line), $m) === 1) {
            $values[$m[1]] = $m[2];
        }
    }

    return $values;
}

it('exists', function () {
    expect(base_path('.env.production.example'))->toBeFile();
});

it('sets the production defaults', function () {
    $values = productionEnvValues();

    expect($values)->toMatchArray([
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'QUEUE_CONNECTION' => 'database',
        'SESSION_SECURE_COOKIE' => 'true',
        'TRUSTED_PROXIES' => '',
    ]);
});

it('holds no secret values', function () {
    $values = productionEnvValues();

    foreach (['APP_KEY', 'DB_PASSWORD', 'MAIL_PASSWORD', 'YOUTUBE_API_KEY'] as $key) {
        expect($values)->toHaveKey($key)
            ->and($values[$key])->toBe('', "$key must be empty");
    }
    expect(array_keys($values))->each->not->toMatch('/^(REDIS|MEMCACHED|AWS)_/');
});

it('lists every setting the app reads', function () {
    $names = [];
    foreach (['lms', 'certificates', 'backup'] as $file) {
        $path = config_path($file.'.php');
        if (is_file($path)) {
            preg_match_all("/env\\('([A-Z0-9_]+)'/", (string) file_get_contents($path), $m);
            array_push($names, ...$m[1]);
        }
    }
    array_push($names,
        'APP_NAME', 'APP_ENV', 'APP_KEY', 'APP_DEBUG', 'APP_URL', 'APP_LOCALE', 'APP_FALLBACK_LOCALE', 'APP_MAINTENANCE_DRIVER',
        'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
        'SESSION_DRIVER', 'SESSION_LIFETIME', 'SESSION_ENCRYPT', 'SESSION_SECURE_COOKIE', 'SESSION_DOMAIN',
        'MAIL_MAILER', 'MAIL_SCHEME', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME',
        'QUEUE_CONNECTION', 'CACHE_STORE', 'FILESYSTEM_DISK', 'LOG_CHANNEL', 'LOG_STACK', 'LOG_LEVEL', 'BCRYPT_ROUNDS',
        'YOUTUBE_API_KEY', 'WATCH_HEARTBEAT_SECONDS', 'BACKUP_PATH', 'BACKUP_KEEP',
    );

    expect(array_keys(productionEnvValues()))->toContain(...array_unique($names));
});

it('explains every setting with a comment', function () {
    $blockHasComment = false;
    $uncommented = [];
    $pending = [];
    foreach ([...productionEnvLines(), ''] as $line) {
        $line = trim($line);
        if ($line === '') {
            if (! $blockHasComment) {
                array_push($uncommented, ...$pending);
            }
            $blockHasComment = false;
            $pending = [];
        } elseif (str_starts_with($line, '#')) {
            $blockHasComment = true;
        } else {
            $pending[] = $line;
        }
    }

    expect($uncommented)->toBe([]);
});
