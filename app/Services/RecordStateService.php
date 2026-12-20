<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\AssetsReport;
use App\Models\CollectionRoute;
use App\Models\FixedInventoryItem;
use App\Models\IssuedAsset;
use App\Models\MilkReport;
use App\Models\MilkVanTimetableRow;
use App\Models\SalesReport;
use App\Models\SupervisorRoute;
use App\Models\UsedAsset;
use App\Models\User;
use App\Models\Zone;
use App\Support\AssetFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Enable, disable, soft delete and restore for every kind of record. People
 * are handled by UserManagementService (they also lose their sign-in tokens).
 *
 * A delete is refused (409) while something else still depends on the record.
 */
class RecordStateService
{
    /** URL type => [permission, model (null = user account), label used in messages and history]. */
    public const TYPES = [
        'admins' => ['admins.manage', null, 'Admin'],
        'sub-admins' => ['sub-admins.manage', null, 'SubAdmin'],
        'supervisors' => ['supervisors.manage', null, 'Supervisor'],
        'vendors' => ['vendors.manage', null, 'Vendor'],
        'routes' => ['routes.manage', CollectionRoute::class, 'Route'],
        'zones' => ['zones.manage', Zone::class, 'Zone'],
        'milk-reports' => ['milk-reports.manage', MilkReport::class, 'Milk report'],
        'sales-reports' => ['sales-reports.manage', SalesReport::class, 'Sales report'],
        'assets-reports' => ['assets-reports.manage', AssetsReport::class, 'Assets report'],
        'timetable-rows' => ['milk-van-timetable.manage', MilkVanTimetableRow::class, 'Timetable row'],
        'issued-assets' => ['issued-assets.manage', IssuedAsset::class, 'Issued assets'],
        'fixed-inventory-items' => ['fixed-inventory.manage', FixedInventoryItem::class, 'Fixed inventory item'],
    ];

    public function __construct(private HistoryLogger $history, private AssetInventoryService $assets) {}

    /** The Sub Admin a record belongs to; null for shared master data (routes, zones). */
    public function ownerId(Model $record): ?int
    {
        return match (true) {
            $record instanceof MilkReport, $record instanceof SalesReport, $record instanceof AssetsReport => (int) $record->getAttribute('uploaded_by'),
            $record instanceof IssuedAsset => (int) $record->getAttribute('sub_admin_id'),
            $record instanceof MilkVanTimetableRow => (int) $record->timetable()->value('sub_admin_id'),
            $record instanceof FixedInventoryItem => (int) $record->inventory()->value('sub_admin_id'),
            default => null,
        };
    }

    public function setDisabled(User $actor, Model $record, bool $disabled): void
    {
        if ((bool) $record->getAttribute('disabled') === $disabled) {
            throw new ApiException($this->label($record).' is already '.($disabled ? 'disabled' : 'enabled').'.', 400);
        }
        $record->forceFill(['disabled' => $disabled])->save();
        $this->log($actor, $record, $disabled ? 'DISABLE' : 'ENABLE', $disabled ? 'disabled' : 'enabled');
    }

    public function delete(User $actor, Model $record): void
    {
        DB::transaction(function () use ($record) {
            $this->assertNotInUse($record);
            if ($record instanceof AssetsReport) {
                $this->assets->remove($record);

                return;
            }
            $record->delete();
            if ($record instanceof FixedInventoryItem) {
                $this->setInCatalog($record, false);
            }
        });
        $this->log($actor, $record, 'DELETE', 'deleted');
    }

    public function restore(User $actor, Model $record): void
    {
        DB::transaction(function () use ($record) {
            if ($record instanceof AssetsReport) {
                $this->assets->restore($record);

                return;
            }
            $this->assertNotReplaced($record);
            $record->forceFill(['deleted_at' => null])->save();
            if ($record instanceof FixedInventoryItem) {
                $this->setInCatalog($record, true);
            }
        });
        $this->log($actor, $record, 'RESTORE', 'restored');
    }

    private function assertNotInUse(Model $record): void
    {
        if ($record instanceof CollectionRoute) {
            $vendors = User::ofRole(Role::Vendor)->where('deleted', false)->where('route', $record->route)->count();
            $supervisors = SupervisorRoute::where('route', $record->route)
                ->whereHas('user', fn ($q) => $q->where('deleted', false))->count();
            if ($vendors + $supervisors > 0) {
                throw new ApiException("Route {$record->route} is used by {$vendors} vendor(s) and {$supervisors} supervisor(s). Change their route first, or disable this route instead.", 409);
            }
        }
        if ($record instanceof Zone) {
            $used = $record->subAdmins()->where('deleted', false)->count();
            if ($used > 0) {
                throw new ApiException("This zone is assigned to {$used} Sub Admin(s). Change their zones before deleting it.", 409);
            }
        }
        if ($record instanceof IssuedAsset) {
            $used = UsedAsset::where('sub_admin_id', $record->getAttribute('sub_admin_id'))->first();
            if ($used !== null && array_sum(AssetFields::fromModel($used)) > 0) {
                throw new ApiException('This Sub Admin has already given some of these assets to vendors. Delete those asset records first, or disable the issued assets instead.', 409);
            }
        }
        if ($record instanceof FixedInventoryItem && $record->getAttribute('used_quantity') > 0) {
            throw new ApiException("{$record->getAttribute('used_quantity')} unit(s) of this item are already used, so it can't be deleted. You can disable it instead.", 409);
        }
    }

    /** A milk report uploaded again after the delete must not be counted twice. */
    private function assertNotReplaced(Model $record): void
    {
        if ($record instanceof MilkReport && MilkReport::where('uploaded_by', $record->uploaded_by)
            ->whereDate('doc_date', $record->doc_date->toDateString())->where('shift', $record->shift)
            ->where('vlc_uploader_code', $record->vlc_uploader_code)->exists()) {
            throw new ApiException('A milk report for this VLC, date and shift was added again after this one was deleted. Delete that one before restoring.', 409);
        }
    }

    /** The catalog is the list of items an Admin may issue. */
    private function setInCatalog(FixedInventoryItem $item, bool $listed): void
    {
        $inventory = $item->inventory;
        $name = $item->getAttribute('item_name');
        $catalog = array_values(array_filter($inventory->catalog ?? [], fn ($c) => mb_strtolower($c) !== mb_strtolower($name)));
        $inventory->update(['catalog' => $listed ? [...$catalog, $name] : $catalog]);
    }

    private function label(Model $record): string
    {
        foreach (self::TYPES as [, $model, $label]) {
            if ($model === $record::class) {
                return $label;
            }
        }

        return 'Record';
    }

    private function log(User $actor, Model $record, string $action, string $verb): void
    {
        $label = $this->label($record);
        $details = match (true) {
            $record instanceof CollectionRoute => ['route' => $record->route],
            $record instanceof Zone => ['zone' => $record->name],
            default => $record->only(['doc_date', 'shift', 'vlc_uploader_code', 'vlc_code', 'rt_no', 'item_name', 'route_number']),
        };
        $this->history->log($actor, [
            'actionType' => $action,
            'targetType' => str_replace(' ', '', ucwords($label)),
            'targetId' => $record->getKey(),
            'subAdminId' => $this->ownerId($record),
            'details' => array_filter($details, fn ($v) => $v !== null && $v !== ''),
            'message' => "{$label} {$verb} by {$actor->role->value}.",
        ]);
    }
}
