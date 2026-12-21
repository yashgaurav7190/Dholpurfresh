<?php

namespace App\Console\Commands;

use App\Services\VendorActivityService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vendors:enable-all {--force : Skip confirmation}')]
#[Description('Enable every disabled vendor, for all SubAdmins (deleted vendors are left alone)')]
class EnableAllVendors extends Command
{
    public function handle(VendorActivityService $activity): int
    {
        $count = $activity->disabledVendors()->count();
        if ($count === 0) {
            $this->info('No disabled vendors.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Enable {$count} disabled vendor(s)?")) {
            return self::FAILURE;
        }
        $this->info("Enabled {$activity->enableAll(null)} vendor(s).");

        return self::SUCCESS;
    }
}
