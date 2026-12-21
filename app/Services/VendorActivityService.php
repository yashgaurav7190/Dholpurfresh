<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\MilkReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Disables vendors that have not supplied milk recently. Runs when a
 * SubAdmin opens the dashboard (as in the Node app), on demand, and daily
 * from the scheduler. A vendor that was enabled again gets the same number of
 * days to send milk before it is disabled again.
 */
class VendorActivityService
{
    public function __construct(private HistoryLogger $history) {}

    /** @return Builder<User> */
    public function disabledVendors(): Builder
    {
        return User::ofRole(Role::Vendor)->where('disabled', true)->where('deleted', false);
    }

    /**
     * Enable every disabled vendor of every Sub Admin. The history entry keeps
     * the IDs, so it stays known who was disabled before.
     *
     * @param  User|null  $actor  null when run from the command line
     */
    public function enableAll(?User $actor): int
    {
        $ids = DB::transaction(function () {
            $ids = $this->disabledVendors()->lockForUpdate()->pluck('id')->all();
            foreach (array_chunk($ids, 1000) as $chunk) {
                User::whereIn('id', $chunk)->update(['disabled' => false, 'enabled_at' => now(), 'updated_at' => now()]);
            }

            return $ids;
        });

        if ($ids !== []) {
            $this->history->log($actor, [
                'actionType' => 'ENABLE',
                'targetType' => Role::Vendor->value,
                'message' => count($ids).' disabled vendor(s) enabled at once by '.($actor ? $actor->role->value : 'the vendors:enable-all command'),
                'details' => ['count' => count($ids)],
                'before' => ['disabledVendorIds' => $ids],
            ]);
        }

        return count($ids);
    }

    /**
     * @return array{disabledCount: int, thresholdDate: string, disabledVendors?: list<int>}
     */
    public function disableInactiveFor(int $subAdminId): array
    {
        $days = max(1, (int) config('dholpur.vendor_inactive_days', 7));
        $threshold = now()->startOfDay()->subDays($days);

        $vendors = User::ofRole(Role::Vendor)->onboardedBy($subAdminId)
            ->where('disabled', false)->where('deleted', false)
            ->where(fn ($q) => $q->whereNull('enabled_at')->orWhere('enabled_at', '<', $threshold))
            ->get(['id', 'vendor_id']);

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
