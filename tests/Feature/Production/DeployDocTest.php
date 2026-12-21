<?php

use Illuminate\Support\Facades\Artisan;

/** The operator guide's text. */
function deployDoc(): string
{
    return (string) file_get_contents(base_path('docs/deploy.md'));
}

it('exists', function () {
    expect(base_path('docs/deploy.md'))->toBeFile();
});

it('only names artisan commands that exist', function () {
    preg_match_all('/php artisan ([a-z][a-z0-9:-]*)/', deployDoc(), $m);
    $names = array_values(array_unique($m[1]));

    expect($names)->not->toBeEmpty()
        ->and($names)->toContain('lms:create-admin', 'lms:doctor', 'lms:backup', 'lms:restore', 'lms:package');

    $registered = array_keys(Artisan::all());
    foreach ($names as $name) {
        expect($registered)->toContain($name);
    }
});

it('only names repo files that exist', function () {
    // Every backticked path under deploy/, docs/ or config/, and every .env.* template. The bare `.env`
    // is the operator's own file (never in the repo), so it is left out.
    preg_match_all('/`((?:deploy|docs|config)\/[^`\s]+|\.env\.[^`\s]+)`/', deployDoc(), $m);
    $paths = array_values(array_unique($m[1]));

    expect($paths)->toContain('deploy/shared-hosting/root.htaccess', 'deploy/nginx/college-lms.conf.example', '.env.production.example');

    foreach ($paths as $path) {
        expect(file_exists(base_path($path)))->toBeTrue("docs/deploy.md names {$path}, which is not in the repo");
    }
});

it('gives the one cron line', function () {
    expect(deployDoc())->toMatch('/\* \* \* \* \* php \S*artisan schedule:run/');
});

it('holds no real-looking secrets', function () {
    $doc = deployDoc();

    expect($doc)->not->toMatch('/base64:[A-Za-z0-9+\/=]{40,}/')
        // A password value; placeholders in angle brackets (`--password="<...>"`) are fine.
        ->and($doc)->not->toMatch('/password=(?![\'"]?<)[^\s`\'"<]+/i');
});
