<?php

namespace App\Console\Commands;

use App\Support\Release\ReleaseManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Builds the upload zip on the developer's machine: a clean export of the committed tree with production
 * vendor/ and public/build/, so the server needs neither Composer nor Node. Never prints file contents.
 */
class PackageRelease extends Command
{
    protected $signature = 'lms:package
        {--output=dist : Folder for the zip (relative to the app root unless absolute)}
        {--skip-build : Do not run composer install and npm build in the export}
        {--slim-fonts : Keep only the fonts certificates need (Latin and Devanagari); a much smaller zip}
        {--source= : Package this folder instead of a git export (tests only; implies --skip-build)}';

    protected $description = 'Build the release zip for upload to a server without Node or Composer';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('lms:package runs on a developer machine, not in production.');

            return self::FAILURE;
        }

        $source = $this->option('source');
        $workDir = null;

        try {
            if ($source) {
                if (! is_dir($source)) {
                    $this->error("Source folder not found: {$source}");

                    return self::FAILURE;
                }
                $root = $source;
                $version = 'source+'.now('UTC')->format('Ymd-His');
            } else {
                $workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'college-lms-package-'.Str::lower(Str::random(10));
                File::ensureDirectoryExists($workDir);
                $root = $workDir.DIRECTORY_SEPARATOR.'app';

                $this->warnAboutUncommittedChanges();
                $this->exportCommittedTree($workDir, $root);
                if (! $this->option('skip-build')) {
                    $this->build($root);
                }
                $version = $this->version();
            }

            return $this->package($root, $version);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if ($workDir !== null) {
                File::deleteDirectory($workDir);
            }
        }
    }

    private function warnAboutUncommittedChanges(): void
    {
        $status = Process::path(base_path())->run('git status --porcelain');
        if ($status->failed()) {
            throw new RuntimeException('git status failed. Run lms:package from the git checkout.');
        }

        $changed = count(array_filter(preg_split('/\R/', $status->output()) ?: []));
        if ($changed > 0) {
            $this->warn("{$changed} changed file(s) are not committed and will not be in the package.");
        }
    }

    private function exportCommittedTree(string $workDir, string $root): void
    {
        $this->info('Exporting the committed tree (git archive HEAD)...');
        $result = Process::path(base_path())->timeout(300)->run('git archive --format=zip HEAD');
        if ($result->failed()) {
            throw new RuntimeException('git archive failed: '.trim($result->errorOutput()));
        }

        $archive = $workDir.DIRECTORY_SEPARATOR.'export.zip';
        file_put_contents($archive, $result->output());

        $zip = new ZipArchive;
        if ($zip->open($archive) !== true || ! $zip->extractTo($root)) {
            throw new RuntimeException('Could not unpack the git export.');
        }
        $zip->close();
        File::delete($archive);
    }

    private function build(string $root): void
    {
        foreach ([
            'composer install --no-dev --optimize-autoloader --no-interaction --no-progress',
            'npm ci',
            'npm run build',
        ] as $command) {
            $this->info("Running {$command}...");
            $result = Process::path($root)->timeout(1800)
                ->run($command, fn (string $type, string $output) => $this->output->write($output));

            if ($result->failed()) {
                throw new RuntimeException("{$command} failed (exit code {$result->exitCode()}).");
            }
        }
    }

    private function version(): string
    {
        $describe = Process::path(base_path())->run('git describe --tags --always');
        $base = $describe->successful() ? trim($describe->output()) : '';

        return ($base !== '' ? $base : 'unknown').'+'.now('UTC')->format('Ymd-His');
    }

    private function package(string $root, string $version): int
    {
        $slim = (bool) $this->option('slim-fonts');
        $files = ReleaseManifest::files($root, $slim);
        $present = array_merge(array_keys($files), ['VERSION']);
        $missing = array_values(array_diff(ReleaseManifest::requiredEntries(), $present));
        if ($missing !== []) {
            $this->error('Missing from the package: '.implode(', ', $missing));

            return self::FAILURE;
        }

        $output = (string) $this->option('output');
        $absolute = preg_match('#^([a-zA-Z]:)?[\\\\/]#', $output) === 1;
        $outputDir = $absolute ? $output : base_path($output);
        File::ensureDirectoryExists($outputDir);
        $zipPath = $outputDir.DIRECTORY_SEPARATOR.'college-lms-'.$version.'.zip';

        try {
            $entries = ReleaseManifest::writeZip($zipPath, $files, ['VERSION' => $version."\n"]);
        } catch (RuntimeException $e) {
            File::delete($zipPath);
            throw $e;
        }

        $this->info("Package: {$zipPath}");
        $this->line('Version: '.$version);
        $this->line(sprintf('Size: %.1f MB, %d files', filesize($zipPath) / 1048576, count($entries)));
        if ($slim) {
            $saved = array_sum(array_map('filesize', array_diff_key(ReleaseManifest::files($root), $files)));
            $this->line(sprintf('Slim fonts: %.1f MB of fonts left out.', $saved / 1048576));
            $this->warn('Slim fonts: certificates show Latin and Devanagari text only; other scripts print as blank boxes.');
        }

        return self::SUCCESS;
    }
}
