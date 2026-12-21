<?php

namespace App\Support\Release;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * What goes into a release zip. Paths are relative to the app root and matched with forward slashes,
 * so the same rules hold on the Windows dev box and on the Linux server.
 */
class ReleaseManifest
{
    /** Folders at the app root that never ship (developer tools, tests, VCS, IDEs, old builds). */
    private const EXCLUDED_DIRS = [
        '.git', '.github', 'node_modules', 'tests', '.superpowers', 'docs/superpowers', 'dist',
        'tools', '.idea', '.vscode', '.fleet', '.nova', '.zed', '.phpunit.cache', 'public/storage',
    ];

    /** Single files at the app root that never ship. */
    private const EXCLUDED_FILES = [
        'public/hot', '.phpunit.result.cache', 'phpunit.xml', '.editorconfig', '.phpactor.json',
    ];

    /** The .gitignore files that keep storage/ and bootstrap/cache/ writable folders in the zip. */
    private const SKELETON_FILES = [
        'storage/app/.gitignore',
        'storage/app/private/.gitignore',
        'storage/app/public/.gitignore',
        'storage/framework/.gitignore',
        'storage/framework/cache/.gitignore',
        'storage/framework/cache/data/.gitignore',
        'storage/framework/sessions/.gitignore',
        'storage/framework/views/.gitignore',
        'storage/framework/testing/.gitignore',
        'storage/logs/.gitignore',
    ];

    /** @return list<string> */
    public static function requiredEntries(): array
    {
        return [
            'artisan',
            'VERSION',
            'public/index.php',
            'public/.htaccess',
            'public/build/manifest.json',
            'vendor/autoload.php',
            'bootstrap/app.php',
            '.env.production.example',
        ];
    }

    /** mPDF's bundled fonts; a slim zip keeps only config('certificates.slim_font_files') of them. */
    private const MPDF_FONT_DIR = 'vendor/mpdf/mpdf/ttfonts/';

    public static function includes(string $relativePath, bool $slimFonts = false): bool
    {
        $path = self::normalise($relativePath);
        $name = basename($path);

        if ($path === '') {
            return false;
        }
        // Any .env* file anywhere (.env, .env.production, .envrc ...), except the two committed templates.
        if (str_starts_with($name, '.env') && ! in_array($path, ['.env.example', '.env.production.example'], true)) {
            return false;
        }
        // Composer credentials.
        if ($name === 'auth.json') {
            return false;
        }
        if (str_ends_with($name, '.log') || in_array($name, ['.DS_Store', 'Thumbs.db'], true)) {
            return false;
        }
        if (in_array($path, self::EXCLUDED_FILES, true) || self::underExcludedDir($path)) {
            return false;
        }
        if ($slimFonts && str_starts_with($path, self::MPDF_FONT_DIR) && ! in_array(substr($path, strlen(self::MPDF_FONT_DIR)), config('certificates.slim_font_files'), true)) {
            return false;
        }
        if (str_starts_with($path, 'storage/')) {
            return in_array($path, self::SKELETON_FILES, true);
        }
        if (str_starts_with($path, 'bootstrap/cache/')) {
            return ! str_ends_with($path, '.php');
        }

        return true;
    }

    /** Whether the walk needs to look inside this folder at all (keeps node_modules etc. out of the scan). */
    public static function descendsInto(string $relativeDir): bool
    {
        return ! self::underExcludedDir(self::normalise($relativeDir));
    }

    /**
     * Every included file under $root, as relative forward-slash path => absolute path, sorted by path.
     * Symbolic links are skipped.
     *
     * @return array<string, string>
     */
    public static function files(string $root, bool $slimFonts = false): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $prefix = strlen($root) + 1;
        $relative = fn (SplFileInfo $file): string => substr(str_replace('\\', '/', $file->getPathname()), $prefix);

        $directories = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
        $filter = new RecursiveCallbackFilterIterator($directories, function (SplFileInfo $file) use ($relative, $slimFonts) {
            if ($file->isLink()) {
                return false;
            }

            return $file->isDir() ? self::descendsInto($relative($file)) : self::includes($relative($file), $slimFonts);
        });

        $files = [];
        foreach (new RecursiveIteratorIterator($filter) as $file) {
            /** @var SplFileInfo $file */
            if ($file->isFile()) {
                $files[$relative($file)] = $file->getPathname();
            }
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * Writes the zip and returns its entry names. $extra holds generated files (path => contents) that
     * replace any file of the same name in the tree.
     *
     * @param  array<string, string>  $files  relative path => absolute path
     * @param  array<string, string>  $extra  relative path => contents
     * @return list<string>
     */
    public static function writeZip(string $zipPath, array $files, array $extra = []): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot create {$zipPath}");
        }

        $entries = [];
        foreach ($files as $relativePath => $absolutePath) {
            if (! array_key_exists($relativePath, $extra)) {
                $zip->addFile($absolutePath, $relativePath);
                $entries[] = $relativePath;
            }
        }
        foreach ($extra as $relativePath => $contents) {
            $zip->addFromString($relativePath, $contents);
            $entries[] = $relativePath;
        }

        if (! $zip->close()) {
            throw new \RuntimeException("Cannot write {$zipPath}");
        }

        return $entries;
    }

    private static function normalise(string $path): string
    {
        return trim(str_replace('\\', '/', $path), '/');
    }

    private static function underExcludedDir(string $path): bool
    {
        foreach (self::EXCLUDED_DIRS as $dir) {
            if ($path === $dir || str_starts_with($path, $dir.'/')) {
                return true;
            }
        }

        return false;
    }
}
