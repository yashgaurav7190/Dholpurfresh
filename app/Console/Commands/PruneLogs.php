<?php

namespace App\Console\Commands;

use App\Logging\LogFiles;
use Illuminate\Console\Command;

class PruneLogs extends Command
{
    protected $signature = 'logs:prune {--days= : Days to keep (default LOG_KEEP_DAYS)}';

    protected $description = 'Delete the dated system logs older than the number of days to keep';

    public function handle(LogFiles $logs): int
    {
        $days = (int) ($this->option('days') ?? config('dholpur.logs.keep_days'));
        $this->info("Deleted {$logs->prune($days)} day(s) of logs older than {$days} days.");

        return self::SUCCESS;
    }
}
