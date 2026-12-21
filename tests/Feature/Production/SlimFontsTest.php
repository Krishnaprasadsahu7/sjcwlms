<?php

use App\Support\Release\ReleaseManifest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->work = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lms-slim-test-'.Str::random(8);
    File::ensureDirectoryExists($this->work);
});

afterEach(function () {
    File::deleteDirectory($this->work);
    app()->detectEnvironment(fn () => 'testing');
});

it('keeps only the slim font list when slim fonts are on', function () {
    $dejavu = 'vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf';
    $sun = 'vendor/mpdf/mpdf/ttfonts/Sun-ExtA.ttf';

    expect(ReleaseManifest::includes($dejavu, true))->toBeTrue()
        ->and(ReleaseManifest::includes($sun, true))->toBeFalse()
        ->and(ReleaseManifest::includes($dejavu))->toBeTrue()
        ->and(ReleaseManifest::includes($sun))->toBeTrue()
        ->and(ReleaseManifest::includes('vendor/mpdf/mpdf/src/Mpdf.php', true))->toBeTrue();
});

it('never ships the tools folder', function () {
    expect(ReleaseManifest::includes('tools/loadtest/run.php'))->toBeFalse()
        ->and(ReleaseManifest::includes('tools/x'))->toBeFalse();
});

it('packages without Sun-ExtA.ttf and prints the saving and warning with --slim-fonts', function () {
    $fixture = $this->work.'/app';
    foreach (['artisan', 'public/index.php', 'public/.htaccess', 'public/build/manifest.json', 'vendor/autoload.php', 'bootstrap/app.php', '.env.production.example',
        'vendor/mpdf/mpdf/ttfonts/Sun-ExtA.ttf', 'vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf'] as $file) {
        File::ensureDirectoryExists(dirname($fixture.'/'.$file));
        file_put_contents($fixture.'/'.$file, str_repeat('x', 2048));
    }

    $this->artisan('lms:package', ['--source' => $fixture, '--output' => $this->work.'/out', '--slim-fonts' => true])
        ->expectsOutputToContain('Slim fonts: certificates show Latin and Devanagari text only; other scripts print as blank boxes.')
        ->expectsOutputToContain('of fonts left out')
        ->assertSuccessful();

    $zip = new ZipArchive;
    $zip->open(glob($this->work.'/out/college-lms-*.zip')[0]);
    expect($zip->locateName('vendor/mpdf/mpdf/ttfonts/Sun-ExtA.ttf'))->toBeFalse()
        ->and($zip->locateName('vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf'))->not->toBeFalse();
    $zip->close();
});
