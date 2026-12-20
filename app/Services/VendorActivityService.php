<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\MilkReport;
use App\Models\User;

/**
 * Disables vendors that have not supplied milk recently. Runs when a
 * SubAdmin opens the dashboard (as in the Node app), on demand, and daily
 * from the scheduler.
 */
class VendorActivityService
{
    /**
     * @return array{disabledCount: int, thresholdDate: string, disabledVendors?: list<int>}
     */
    public function disableInactiveFor(int $subAdminId): array
    {
        $days = max(1, (int) config('dholpur.vendor_inactive_days', 7));
        $threshold = now()->startOfDay()->subDays($days);

        $vendors = User::ofRole(Role::Vendor)->onboardedBy($subAdminId)
            ->where('disabled', false)->where('deleted', false)->get(['id', 'vendor_id']);

        $codes = $vendors->pluck('vendor_id')->filter()->values();
        $active = $codes->isEmpty() ? collect() : MilkReport::query()->enabled()
            ->whereIn('vlc_uploader_code', $codes)
            ->where('doc_date', '>=', $threshold->toDateString())
            ->distinct()->pluck('vlc_uploader_code');

        $inactiveIds = $vendors->reject(fn ($v) => $v->vendor_id && $active->contains($v->vendor_id))
            ->pluck('id')->values()->all();

        $result = ['disabledCount' => 0, 'thresholdDate' => $threshold->toIso8601String()];
        if ($inactiveIds === []) {
            return $result;
        }

        $result['disabledCount'] = User::whereIn('id', $inactiveIds)->update(['disabled' => true, 'updated_at' => now()]);
        $result['disabledVendors'] = $inactiveIds;

        return $result;
    }
}
