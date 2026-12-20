<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\VendorActivityService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vendors:disable-inactive')]
#[Description('Disable vendors with no milk report in VENDOR_INACTIVE_DAYS days, for every SubAdmin')]
class DisableInactiveVendors extends Command
{
    public function handle(VendorActivityService $activity): int
    {
        $total = 0;
        User::ofRole(Role::SubAdmin)->pluck('id')->each(function (int $id) use ($activity, &$total) {
            $total += $activity->disableInactiveFor($id)['disabledCount'];
        });
        $this->info("Disabled {$total} inactive vendor(s).");

        return self::SUCCESS;
    }
}
