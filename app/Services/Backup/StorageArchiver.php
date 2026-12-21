<?php

namespace App\Services\Backup;

use FilesystemIterator;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Zips the private (`local`) and `public` storage disks under `private/` and `public/` entry prefixes.
 * `.gitignore` files, the folder the archive is written to and config('backup.path') are left out.
 */
class StorageArchiver
{
    public static function available(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /** @return array{files: int, bytes: int} */
    public function archive(string $zipPath): array
    {
        if (! self::available()) {
            throw new RuntimeException('The PHP zip extension is not installed, so files can\'t be backed up.');
        }

        set_time_limit(0);
        $part = $zipPath.'.part';
        $excluded = array_values(array_filter(array_unique([
            self::normalise(dirname($zipPath)),
            self::normalise((string) config('backup.path')),
        ])));
        $zip = new ZipArchive;
        if ($zip->open($part, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create '.basename($part).'.');
        }

        $files = $bytes = 0;
        try {
            foreach (['local' => 'private', 'public' => 'public'] as $disk => $prefix) {
                $root = Storage::disk($disk)->path('');
                if (! is_dir($root)) {
                    continue;
                }
                $rootNorm = rtrim(self::normalise($root), '/').'/';

                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                );
                /** @var SplFileInfo $file */
                foreach ($iterator as $file) {
                    if (! $file->isFile() || $file->getFilename() === '.gitignore') {
                        continue;
                    }
                    $full = self::normalise($file->getPathname());
                    foreach ($excluded as $folder) {
                        if (self::inside($full, $folder)) {
                            continue 2;
                        }
                    }
                    if (! $zip->addFile($file->getPathname(), $prefix.'/'.substr($full, strlen($rootNorm)))) {
                        throw new RuntimeException('Could not add a file to the archive.');
                    }
                    $files++;
                    $bytes += $file->getSize();
                }
            }

            if ($files === 0) {
                // An empty ZipArchive writes no file at all; keep a marker so every backup has its zip.
                $zip->addFromString('README.txt', "No stored files at backup time.\n");
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish '.basename($part).'.');
            }
            $zip = null;
            if (! rename($part, $zipPath)) {
                throw new RuntimeException('Could not rename '.basename($part).'.');
            }
        } catch (Throwable $e) {
            if ($zip !== null) {
                @$zip->close();
            }
            @unlink($part);

            throw $e;
        }

        return ['files' => $files, 'bytes' => $bytes];
    }

    /** Absolute path with forward slashes; resolves through the deepest folder that exists. */
    public static function normalise(string $path): string
    {
        if ($path === '') {
            return '';
        }
        $path = str_replace('\\', '/', $path);
        $tail = '';
        $probe = rtrim($path, '/');
        while ($probe !== '' && ($real = realpath($probe)) === false) {
            $parent = dirname($probe);
            if ($parent === $probe) {
                return rtrim($path, '/');
            }
            $tail = '/'.basename($probe).$tail;
            $probe = $parent;
        }

        return rtrim(str_replace('\\', '/', $real ?? $probe), '/').$tail;
    }

    /** Whether $path is $folder or inside it (case-insensitive on Windows). */
    public static function inside(string $path, string $folder): bool
    {
        $path = rtrim($path, '/').'/';
        $folder = rtrim($folder, '/').'/';

        return PHP_OS_FAMILY === 'Windows'
            ? str_starts_with(strtolower($path), strtolower($folder))
            : str_starts_with($path, $folder);
    }
}
