<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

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
        ->not->toContain('RewriteBase')
        ->toContain('.env');
});

function rootHtaccess(): string
{
    return (string) file_get_contents(base_path('deploy/shared-hosting/root.htaccess'));
}

it('fails closed when mod_rewrite is missing', function () {
    expect(preg_match('/<IfModule !mod_rewrite\.c>(.*?)\n<\/IfModule>/s', rootHtaccess(), $m))->toBe(1)
        ->and($m[1])->toContain('Require all denied')
        ->toContain('Deny from all');
});

it('denies secret and data file names even without the rewrite rules', function (string $name, bool $denied) {
    expect(preg_match('/<FilesMatch "([^"]+)">/', rootHtaccess(), $m))->toBe(1)
        ->and(preg_match('#'.$m[1].'#', $name))->toBe($denied ? 1 : 0);
})->with([
    ['.env', true],
    ['.env.production', true],
    ['.git', true],
    ['.htpasswd', true],
    ['db-2026-12-21.sql.gz', true],
    ['db.sql', true],
    ['laravel.log', true],
    ['database.sqlite', true],
    ['storage-2026.zip', true],
    ['phpunit.xml', true],
    ['auth.json', true],
    ['composer.json', true],
    ['composer.lock', true],
    ['package.json', true],
    ['artisan', true],
    ['VERSION', true],
    ['index.php', false],
    ['app-abc.js', false],
    ['app-abc.css', false],
    ['manifest.json', false],
    ['GreatVibes-Regular.ttf', false],
]);

it('serves .well-known from the app root before the catch-all', function () {
    $htaccess = rootHtaccess();
    $wellKnown = strpos($htaccess, 'RewriteRule ^\.well-known/ - [L]');

    expect($wellKnown)->not->toBeFalse()
        ->and($wellKnown)->toBeLessThan(strpos($htaccess, 'RewriteRule ^(.*)$ public/$1 [L]'));
});

it('redirects trailing slashes at the root so /public never leaks', function () {
    $htaccess = rootHtaccess();
    $redirect = strpos($htaccess, 'RewriteRule ^ %1 [L,R=301]');

    expect($htaccess)->toContain('RewriteCond %{REQUEST_FILENAME} !-d')
        ->toContain('RewriteCond %{REQUEST_URI} (.+)/$')
        ->and($redirect)->not->toBeFalse()
        ->and($redirect)->toBeLessThan(strpos($htaccess, 'RewriteRule ^(.*)$ public/$1 [L]'));
});

it('tells the operator to fix $appBase when the app is not found, without printing paths', function () {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-shim-'.Str::random(8);
    File::ensureDirectoryExists($dir.'/public_html');
    copy(base_path('deploy/shared-hosting/public_html-index.php'), $dir.'/public_html/index.php');

    try {
        $result = Process::run([PHP_BINARY, $dir.'/public_html/index.php']);
    } finally {
        File::deleteDirectory($dir);
    }

    expect($result->output())->toContain('$appBase')
        ->not->toContain(basename($dir))
        ->not->toContain('college-lms/vendor');
});

it('ships a valid public_html index shim', function () {
    $file = base_path('deploy/shared-hosting/public_html-index.php');
    $php = (string) file_get_contents($file);

    $lint = Process::run([PHP_BINARY, '-l', $file]);
    expect($lint->successful())->toBeTrue($lint->output().$lint->errorOutput());

    expect($php)->toContain('$app->usePublicPath(__DIR__)')
        ->toContain("\$appBase = dirname(__DIR__).'/college-lms';")
        ->toContain("require \$appBase.'/vendor/autoload.php'")
        ->toContain("is_file(\$appBase.'/vendor/autoload.php')")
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
        ->toContain('return 301 https://')
        ->toContain('certbot certonly --webroot')
        ->and(strpos($conf, 'First run'))->toBeLessThan(strpos($conf, 'server {'));
});

it('guards the trailing-slash redirect against protocol-relative open redirects', function (string $file) {
    $htaccess = str_replace("\r\n", "\n", (string) file_get_contents(base_path($file)));
    $guard = 'RewriteCond %{REQUEST_URI} !^/[/\\\\]';

    $slash = strpos($htaccess, 'RewriteCond %{REQUEST_URI} (.+)/$');
    $at = strpos($htaccess, $guard);
    expect($slash)->not->toBeFalse()
        ->and($at)->not->toBeFalse()
        ->and($at)->toBeGreaterThan($slash)
        ->and($at)->toBeLessThan(strpos($htaccess, 'RewriteRule ^ %1 [L,R=301]', $slash));
    // The pattern really refuses //evil.example/ and /\evil.example/ and lets /login/ through.
    expect(preg_match('#^/[/\\\\]#', '//evil.example/'))->toBe(1)
        ->and(preg_match('#^/[/\\\\]#', '/\\evil.example/'))->toBe(1)
        ->and(preg_match('#^/[/\\\\]#', '/login/'))->toBe(0);
})->with(['deploy/shared-hosting/root.htaccess', 'public/.htaccess']);

it('sends plain http to https in the public .htaccess, except Let\'s Encrypt checks', function () {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));

    expect($htaccess)->toContain('RewriteCond %{HTTPS} !=on')
        ->toContain('RewriteCond %{HTTP:X-Forwarded-Proto} !=https')
        ->toContain('RewriteCond %{REQUEST_URI} !^/\.well-known/')
        ->toContain('RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]')
        // Before the front-controller rule, or it would never run.
        ->and(strpos($htaccess, 'https://%{HTTP_HOST}'))->toBeLessThan(strpos($htaccess, 'RewriteRule ^ index.php'));
});
