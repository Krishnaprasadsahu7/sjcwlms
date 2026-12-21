<?php

use App\Support\Release\ReleaseManifest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

const PACKAGE_FIXTURE_FILES = [
    'artisan',
    'public/index.php',
    'public/.htaccess',
    'public/build/manifest.json',
    'vendor/autoload.php',
    'vendor/acme/lib/tests/LibTest.php',
    'bootstrap/app.php',
    'bootstrap/cache/.gitignore',
    'bootstrap/cache/packages.php',
    '.env',
    '.env.production',
    '.env.example',
    '.env.production.example',
    'tests/x.php',
    'node_modules/a.js',
    '.git/HEAD',
    '.superpowers/a',
    'storage/app/.gitignore',
    'storage/app/private/.gitignore',
    'storage/app/private/certificates/a.pdf',
    'storage/framework/.gitignore',
    'storage/framework/sessions/.gitignore',
    'storage/framework/sessions/abc',
    'storage/logs/.gitignore',
    'storage/logs/laravel.log',
    'config/backup.php',
    'resources/views/errors/500.blade.php',
    'docs/deploy.md',
    'docs/superpowers/plans/x.md',
    'deploy/nginx/college-lms.conf.example',
    'phpunit.xml',
];

beforeEach(function () {
    $this->work = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-package-test-'.Str::random(8);
    $this->fixture = $this->work.DIRECTORY_SEPARATOR.'app';
    $this->out = $this->work.DIRECTORY_SEPARATOR.'out';

    foreach (PACKAGE_FIXTURE_FILES as $file) {
        $path = $this->fixture.'/'.$file;
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $file === '.env' ? "APP_KEY=base64:SECRETSECRET\nDB_PASSWORD=hunter2\n" : "x {$file}\n");
    }
});

afterEach(function () {
    File::deleteDirectory($this->work);
    app()->detectEnvironment(fn () => 'testing');
});

/** @return list<string> entry names of the single zip in $dir */
function packagedEntries(string $dir): array
{
    $zips = glob($dir.'/college-lms-*.zip');
    expect($zips)->toHaveCount(1);

    $zip = new ZipArchive;
    expect($zip->open($zips[0]))->toBeTrue();
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $version = $zip->getFromName('VERSION');
    $zip->close();

    expect(trim((string) $version))->not->toBe('');

    return $names;
}

it('packages the tree without secrets, tests or storage contents', function () {
    Process::fake();

    $this->artisan('lms:package', ['--source' => $this->fixture, '--output' => $this->out])->assertSuccessful();

    Process::assertNothingRan();
    $entries = packagedEntries($this->out);

    expect($entries)->toContain(...ReleaseManifest::requiredEntries())
        ->toContain(
            'storage/app/.gitignore',
            'storage/app/private/.gitignore',
            'storage/framework/.gitignore',
            'storage/framework/sessions/.gitignore',
            'storage/logs/.gitignore',
            'bootstrap/cache/.gitignore',
            '.env.example',
            'config/backup.php',
            'resources/views/errors/500.blade.php',
            'docs/deploy.md',
            'deploy/nginx/college-lms.conf.example',
            'vendor/acme/lib/tests/LibTest.php',
        );

    expect($entries)->not->toContain(
        '.env',
        '.env.production',
        'storage/app/private/certificates/a.pdf',
        'storage/logs/laravel.log',
        'storage/framework/sessions/abc',
        'bootstrap/cache/packages.php',
        'phpunit.xml',
    );

    foreach ($entries as $entry) {
        expect($entry)->not->toContain('\\')
            ->not->toStartWith('/')
            ->and(Str::startsWith($entry, ['tests/', 'node_modules/', '.git/', '.superpowers/', 'docs/superpowers/']))->toBeFalse();
    }
});

it('fails when a required file is missing', function () {
    File::delete($this->fixture.'/public/build/manifest.json');

    $this->artisan('lms:package', ['--source' => $this->fixture, '--output' => $this->out])
        ->expectsOutputToContain('public/build/manifest.json')
        ->assertFailed();

    expect(glob($this->out.'/*.zip') ?: [])->toBe([]);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('lms:package', ['--source' => $this->fixture, '--output' => $this->out])->assertFailed();

    expect(is_dir($this->out))->toBeFalse();
});

it('prints no env values', function () {
    $this->artisan('lms:package', ['--source' => $this->fixture, '--output' => $this->out])
        ->doesntExpectOutputToContain('SECRETSECRET')
        ->doesntExpectOutputToContain('hunter2')
        ->assertSuccessful();
});

/** The bytes `git archive --format=zip HEAD` would print for the fixture tree. */
function fixtureArchive(string $fixture, string $work): string
{
    $path = $work.'/archive.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (PACKAGE_FIXTURE_FILES as $file) {
        if (is_file($fixture.'/'.$file)) {
            $zip->addFile($fixture.'/'.$file, $file);
        }
    }
    $zip->close();

    return (string) file_get_contents($path);
}

it('exports from git, builds in the export and names the zip after the version', function () {
    File::delete($this->fixture.'/public/build/manifest.json'); // as in git: the build makes it
    $archive = fixtureArchive($this->fixture, $this->work);

    Process::fake([
        'git status*' => Process::result(''),
        'git describe*' => Process::result("ebbb50c\n"),
        'git archive*' => Process::result($archive),
        'npm run build' => function ($process) {
            File::ensureDirectoryExists($process->path.'/public/build');
            file_put_contents($process->path.'/public/build/manifest.json', '{}');

            return Process::result('built');
        },
        '*' => Process::result(''),
    ]);

    $this->artisan('lms:package', ['--output' => $this->out])->assertSuccessful();

    Process::assertRan(fn ($process) => $process->command === 'composer install --no-dev --optimize-autoloader --no-interaction --no-progress');
    Process::assertRan(fn ($process) => $process->command === 'npm ci');
    Process::assertRan(fn ($process) => $process->command === 'npm run build');
    expect(glob($this->out.'/college-lms-ebbb50c+*.zip'))->toHaveCount(1)
        ->and(packagedEntries($this->out))->toContain('public/build/manifest.json')->not->toContain('.env');
});

it('stops on a failed build step', function () {
    $archive = fixtureArchive($this->fixture, $this->work);

    Process::fake([
        'git status*' => Process::result(''),
        'git archive*' => Process::result($archive),
        'composer install*' => Process::result(errorOutput: 'boom', exitCode: 1),
        '*' => Process::result(''),
    ]);

    $this->artisan('lms:package', ['--output' => $this->out])->assertFailed();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'composer install'));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'npm'));
    expect(glob($this->out.'/*.zip') ?: [])->toBe([]);
});

it('warns about uncommitted changes', function () {
    Process::fake([
        'git status*' => Process::result(" M app/Foo.php\n"),
        '*' => Process::result(errorOutput: 'stop here', exitCode: 1),
    ]);

    $this->artisan('lms:package', ['--output' => $this->out])
        ->expectsOutputToContain('not committed')
        ->assertFailed();
});

describe('ReleaseManifest', function () {
    it('includes and excludes by path', function (string $path, bool $included) {
        expect(ReleaseManifest::includes($path))->toBe($included);
    })->with([
        ['.env', false],
        ['.env.production', false],
        ['.env.backup', false],
        ['.env.example', true],
        ['.env.production.example', true],
        ['.envrc', false],
        ['.env-old', false],
        ['.env_backup', false],
        ['config/.env.example', false],
        ['auth.json', false],
        ['vendor/acme/lib/auth.json', false],
        ['storage\\logs\\laravel.log', false],
        ['storage\\logs\\.gitignore', true],
        ['storage/framework/cache/data/.gitignore', true],
        ['storage/framework/cache/data/ab/cd/file', false],
        ['storage/app/backups/db.sql.gz', false],
        ['bootstrap/cache/config.php', false],
        ['bootstrap/providers.php', true],
        ['public/hot', false],
        ['public/storage', false],
        ['public/build/assets/app.js', true],
        ['.idea/workspace.xml', false],
        ['.vscode/settings.json', false],
        ['.editorconfig', false],
        ['.phpunit.result.cache', false],
        ['dist/college-lms-x.zip', false],
        ['app/Models/User.php', true],
        ['VERSION', true],
        ['vendor/acme/lib/tests/LibTest.php', true],
        ['vendor/acme/lib/debug.log', false],
    ]);
});
