<?php

namespace App\Support\Health;

use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Singleton;
use Throwable;

/**
 * Proof that cron runs `schedule:run`: `lms:heartbeat` (scheduled every minute) writes the time to a file.
 * A file only, no database or cache store, so it works with any cache driver and while the database is down.
 */
#[Singleton]
class SchedulerHeartbeat
{
    private readonly string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? storage_path('framework/schedule-heartbeat');
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Writes the current UTC time atomically: a temp file in the same folder, then a rename over the old one. */
    public function beat(): void
    {
        $dir = dirname($this->path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $tmp = $this->path.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($tmp, CarbonImmutable::now('UTC')->toIso8601String());
        if (! @rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException('Could not write the scheduler heartbeat file.');
        }
    }

    /** The last heartbeat, or null when the file is missing or unreadable. */
    public function last(): ?CarbonImmutable
    {
        if (! is_file($this->path)) {
            return null;
        }

        $raw = trim((string) @file_get_contents($this->path));
        if ($raw === '') {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat(DATE_ATOM, $raw) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
