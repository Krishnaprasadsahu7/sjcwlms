<?php

namespace App\Console\Commands;

use App\Support\Health\SchedulerHeartbeat;
use Illuminate\Console\Command;

class Heartbeat extends Command
{
    protected $signature = 'lms:heartbeat';

    protected $description = 'Record that the scheduler ran (run every minute by schedule:run; read by lms:doctor)';

    public function handle(SchedulerHeartbeat $heartbeat): int
    {
        $heartbeat->beat();

        return self::SUCCESS;
    }
}
