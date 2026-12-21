<?php

namespace App\Console\Commands;

use App\Support\Health\CheckResult;
use App\Support\Health\HealthCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class Doctor extends Command
{
    protected $signature = 'lms:doctor
        {--strict : Treat warnings as problems too}
        {--json : Print the results as JSON}';

    protected $description = 'Check that this server is ready to run the LMS (PHP, folders, .env, database, cron, email, backups)';

    public function handle(HealthCheck $health): int
    {
        $results = $health->run('cli');

        $failed = HealthCheck::hasFailures($results) || ($this->option('strict') && HealthCheck::hasWarnings($results));

        if ($this->option('json')) {
            $this->line(json_encode(array_map(fn (CheckResult $r) => $r->toArray(), $results), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $this->table(['Status', 'Check', 'Detail'], array_map(fn (CheckResult $r) => [
            strtoupper($r->status),
            $r->key,
            $r->detail.($r->fix !== null && in_array($r->status, [CheckResult::FAIL, CheckResult::WARN], true) ? "\nFix: ".$r->fix : ''),
        ], $results));

        $problems = collect($results)->where('status', CheckResult::FAIL)->count();
        $warnings = collect($results)->where('status', CheckResult::WARN)->count();

        if ($problems === 0 && $warnings === 0) {
            $this->info('All checks passed.');
        } else {
            $line = $problems.' '.Str::plural('problem', $problems).', '.$warnings.' '.Str::plural('warning', $warnings);
            $problems > 0 ? $this->error($line) : $this->warn($line);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
