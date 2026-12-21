<?php

namespace App\Support\Health;

/**
 * The one place the readiness thresholds live (lms:doctor and the System health card read them from here).
 */
final class Requirements
{
    public const PHP_MIN = '8.3.0';

    /**
     * Required PHP extensions: Laravel, mPDF, PhpSpreadsheet, GD WebP/PNG re-encoding, backups (zip, zlib).
     * Matches `composer check-platform-reqs --no-dev` (json and pcre are part of every PHP 8 build), plus
     * curl (Guzzle's handler for the YouTube API) and pdo/pdo_mysql (the database).
     */
    public const EXTENSIONS = [
        'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'iconv', 'json', 'libxml', 'mbstring',
        'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'simplexml', 'tokenizer', 'xml', 'xmlreader',
        'xmlwriter', 'zip', 'zlib',
    ];

    /** Not used today; Laravel's Number helpers need it. Missing = warn. */
    public const OPTIONAL_EXTENSIONS = ['intl'];

    public const MEMORY_MIN = '256M';

    /** The largest upload is a 20 MB lesson notes PDF (LessonRequest max:20480). */
    public const UPLOAD_MIN = '20M';

    public const POST_MIN = '24M';

    /** Web requests shorter than this can cut off certificate PDFs and imports. */
    public const EXECUTION_MIN_SECONDS = 60;

    public const HEARTBEAT_MAX_AGE_SECONDS = 300;

    /** A heartbeat stamped further ahead than this means the server clock is off. */
    public const HEARTBEAT_MAX_FUTURE_SECONDS = 120;

    public const JOB_MAX_WAIT_SECONDS = 900;

    public const BACKUP_MAX_AGE_HOURS = 26;

    /** A php.ini size ("256M", "1G", "512K", "20971520") in bytes; -1 (unlimited) is PHP_INT_MAX. */
    public static function bytes(string $ini): int
    {
        $ini = strtolower(trim($ini));
        if ($ini === '-1') {
            return PHP_INT_MAX;
        }
        if ($ini === '') {
            return 0;
        }

        $unit = substr($ini, -1);
        $number = (int) $ini;

        return match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
