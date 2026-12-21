<?php

use Illuminate\Support\Facades\Process;

/** @return list<string> the PCRE patterns of the RewriteRules that answer 403 */
function rootHtaccessDenyPatterns(): array
{
    preg_match_all('/^\s*RewriteRule\s+(\S+)\s+-\s+\[[^\]]*\bF\b[^\]]*\]/m', (string) file_get_contents(base_path('deploy/shared-hosting/root.htaccess')), $m);

    return $m[1];
}

function rootHtaccessDenies(string $path): bool
{
    foreach (rootHtaccessDenyPatterns() as $pattern) {
        if (preg_match('#'.str_replace('#', '\#', $pattern).'#', $path) === 1) {
            return true;
        }
    }

    return false;
}

it('denies secrets, code and data folders in the root .htaccess', function (string $path) {
    expect(rootHtaccessDenies($path))->toBeTrue("{$path} should be denied");
})->with([
    '.env',
    '.env.production',
    '.git/HEAD',
    'storage/app/backups/db-2026.sql.gz',
    'storage/logs/laravel.log',
    'vendor/autoload.php',
    'bootstrap/app.php',
    'bootstrap/cache/config.php',
    'database/seeders/DatabaseSeeder.php',
    'config/app.php',
    'app/Models/User.php',
    'resources/views/welcome.blade.php',
    'routes/web.php',
    'tests/Pest.php',
    'deploy/nginx/college-lms.conf.example',
    'docs/deploy.md',
    'lang/en.json',
    'composer.json',
    'composer.lock',
    'package.json',
    'package-lock.json',
    'artisan',
    'VERSION',
]);

it('lets app urls through the root .htaccess', function (string $path) {
    expect(rootHtaccessDenies($path))->toBeFalse("{$path} should not be denied");
})->with([
    '',
    'login',
    'build/assets/app-abc.js',
    'verify/ABC123',
    'approvals',
    'configure',
    'media/courses/x.webp',
    '.well-known/acme-challenge/token',
]);

it('rewrites everything else into public/', function () {
    $htaccess = (string) file_get_contents(base_path('deploy/shared-hosting/root.htaccess'));

    expect($htaccess)->toContain('RewriteEngine On')
        ->toContain('RewriteRule ^(.*)$ public/$1 [L]')
        ->toContain('# RewriteBase')
        ->toContain('.env');
});

it('ships a valid public_html index shim', function () {
    $file = base_path('deploy/shared-hosting/public_html-index.php');
    $php = (string) file_get_contents($file);

    $lint = Process::run([PHP_BINARY, '-l', $file]);
    expect($lint->successful())->toBeTrue($lint->output().$lint->errorOutput());

    expect($php)->toContain('$app->usePublicPath(__DIR__)')
        ->toContain("\$appBase = dirname(__DIR__).'/college-lms';")
        ->toContain("require \$appBase.'/vendor/autoload.php'")
        ->toContain("require_once \$appBase.'/bootstrap/app.php'")
        ->toContain("\$appBase.'/storage/framework/maintenance.php'")
        ->and(preg_match_all('/\$appBase\s*=(?!=)/', $php))->toBe(1)
        ->and(strpos($php, 'usePublicPath'))->toBeLessThan(strpos($php, 'handleRequest'));
});

it('ships an nginx example for Laravel', function () {
    $conf = (string) file_get_contents(base_path('deploy/nginx/college-lms.conf.example'));

    expect($conf)->toMatch('/^\s*root\s+\S+\/public;/m')
        ->toContain('index index.php;')
        ->toContain('try_files $uri $uri/ /index.php?$query_string;')
        ->toContain('client_max_body_size 24M;')
        ->toContain('location ~ /\.(?!well-known)')
        ->toContain('deny all;')
        ->toContain('fastcgi_pass')
        ->toContain('listen 443 ssl')
        ->toContain('return 301 https://');
});
