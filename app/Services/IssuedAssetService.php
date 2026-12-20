<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\IssuedAsset;
use App\Models\UsedAsset;
use App\Models\User;
use App\Support\AssetFields;
use Illuminate\Support\Facades\DB;

/**
 * Assets an Admin issues to a SubAdmin (one record per SubAdmin).
 */
class IssuedAssetService
{
    public function __construct(private HistoryLogger $history) {}

    public function create(User $admin, int $subAdminId, array $data): IssuedAsset
    {
        User::ofRole(Role::SubAdmin)->findOr($subAdminId, fn () => throw new ApiException('SubAdmin not found.', 404));
        $existing = IssuedAsset::withTrashed()->where('sub_admin_id', $subAdminId)->first();
        if ($existing && ! $existing->trashed()) {
            throw new ApiException('Issued assets report already exists for this sub-admin. Please use update instead.', 409);
        }

        // One record per Sub Admin: a deleted one is reused, keeping its old values as history.
        $existing?->history()->create(['changed_on' => now(), ...AssetFields::toColumns(AssetFields::fromModel($existing))]);
        $issued = $existing?->forceFill(['deleted_at' => null, 'disabled' => false]) ?? new IssuedAsset;
        $issued->fill([
            'uploaded_on' => now(),
            'sub_admin_id' => $subAdminId,
            ...AssetFields::toColumns($this->quantities($data)),
        ]);
        $issued->uploaded_by = $admin->id;
        $issued->save();

        $this->history->log($admin, [
            'actionType' => 'CREATE', 'targetType' => 'IssuedAssets', 'targetId' => $issued->id,
            'subAdminId' => $subAdminId, 'message' => "Assets issued to SubAdmin {$subAdminId}",
        ]);

        return $issued->load('history');
    }

    /**
     * Update issued quantities. A quantity can not drop below what the
     * SubAdmin has already handed out (added safeguard: the Node code
     * allowed it and stock could go negative).
     */
    public function update(User $admin, IssuedAsset $issued, array $data): IssuedAsset
    {
        return DB::transaction(function () use ($admin, $issued, $data) {
            $issued = IssuedAsset::whereKey($issued->id)->lockForUpdate()->firstOrFail();
            $old = AssetFields::fromModel($issued);
            $new = $this->quantities($data, $old);

            $used = UsedAsset::where('sub_admin_id', $issued->sub_admin_id)->first();
            if ($used) {
                $usedQ = AssetFields::fromModel($used);
                $errors = [];
                foreach (AssetFields::keys() as $key) {
                    if ($new[$key] < $usedQ[$key]) {
                        $errors[] = ['field' => $key, 'error' => AssetFields::LABELS[$key]." cannot be below the {$usedQ[$key]} already used."];
                    }
                }
                if ($errors) {
                    throw new ApiException('Issued quantity cannot be lower than the quantity already used.', 400, ['detailedErrors' => $errors]);
                }
            }

            if ($new !== $old) {
                $issued->history()->create(['changed_on' => now(), ...AssetFields::toColumns($old)]);
                $issued->fill(AssetFields::toColumns($new))->save();
                $this->history->log($admin, [
                    'actionType' => 'UPDATE', 'targetType' => 'IssuedAssets', 'targetId' => $issued->id,
                    'subAdminId' => $issued->sub_admin_id, 'before' => $old, 'after' => $new,
                    'message' => "Issued assets updated for SubAdmin {$issued->sub_admin_id}",
                ]);
            }

            return $issued->load('history');
        });
    }

    /** @return array<string, int> */
    private function quantities(array $data, array $fallback = []): array
    {
        $out = [];
        foreach (AssetFields::keys() as $key) {
            $value = $data[$key] ?? null;
            $out[$key] = ($value === null || $value === '') ? ($fallback[$key] ?? 0) : (int) $value;
        }

        return $out;
    }
}
