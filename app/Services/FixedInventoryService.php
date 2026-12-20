<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\FixedInventory;
use App\Models\FixedInventoryItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Fixed (non-asset) inventory an Admin issues to a SubAdmin from an uploaded
 * master list, and the SubAdmin's consumption of it.
 */
class FixedInventoryService
{
    private const ITEM_HEADERS = ['item', 'item name', 'asset', 'asset name', 'name', 'fixed assets items'];

    private const QUANTITY_HEADERS = ['quantity', 'qty', 'total', 'issued', 'issued quantity', 'count'];

    public function __construct(private SpreadsheetReader $reader, private HistoryLogger $history) {}

    public function forSubAdmin(int $subAdminId, bool $deletedItems = false): FixedInventory
    {
        return FixedInventory::with(['items' => fn ($q) => $deletedItems ? $q->onlyTrashed() : $q, 'items.history'])->firstOrNew(['sub_admin_id' => $subAdminId]);
    }

    /** @param list<array{itemName: string, issuedQuantity: int|float}> $items */
    public function issue(User $admin, int $subAdminId, array $items): FixedInventory
    {
        $clean = array_map(fn ($i) => ['itemName' => trim((string) $i['itemName']), 'issuedQuantity' => (int) ($i['issuedQuantity'] ?? 0)], $items);
        if (collect($clean)->contains(fn ($i) => $i['itemName'] === '' || $i['issuedQuantity'] < 0)) {
            throw new ApiException('Each item needs a name and a valid quantity.', 400);
        }
        if (collect($clean)->map(fn ($i) => mb_strtolower($i['itemName']))->duplicates()->isNotEmpty()) {
            throw new ApiException('Duplicate item names are not allowed.', 409);
        }
        $this->assertSubAdmin($subAdminId);

        return DB::transaction(function () use ($admin, $subAdminId, $clean) {
            $inventory = FixedInventory::where('sub_admin_id', $subAdminId)->lockForUpdate()->first();
            if (! $inventory || empty($inventory->catalog)) {
                throw new ApiException('Upload the Fixed Inventory master list before issuing quantities.', 400);
            }
            $catalog = collect($inventory->catalog)->map(fn ($c) => mb_strtolower($c));
            foreach ($clean as $item) {
                if (! $catalog->contains(mb_strtolower($item['itemName']))) {
                    throw new ApiException("{$item['itemName']} is not in the fixed inventory catalog.", 400);
                }
            }

            $this->applyIssued($inventory, $clean, $admin, 'Admin updated issued quantity', 'Admin issued fixed inventory');

            $this->history->log($admin, [
                'actionType' => 'FIXED_INVENTORY_ISSUED', 'targetType' => 'FixedInventory', 'targetId' => $inventory->id,
                'subAdminId' => $subAdminId, 'message' => "Fixed inventory issued to SubAdmin {$subAdminId}",
            ]);

            return $inventory->load('items.history');
        });
    }

    public function upload(User $admin, int $subAdminId, UploadedFile $file): FixedInventory
    {
        $this->assertSubAdmin($subAdminId);
        $matrix = $this->reader->matrix($file->getRealPath(), formatted: true)['matrix'];

        $headerIndex = null;
        foreach ($matrix as $i => $row) {
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) >= 2) {
                $headerIndex = $i;
                break;
            }
        }
        if ($headerIndex === null) {
            throw new ApiException('Could not find an Excel header row.', 400);
        }

        $headers = array_map(fn ($c, $i) => trim((string) $c) !== '' ? trim((string) $c) : 'Column '.($i + 1), $matrix[$headerIndex], array_keys($matrix[$headerIndex]));
        $norm = fn ($v) => trim(preg_replace('/\s+/', ' ', preg_replace('/[._-]+/', ' ', mb_strtolower((string) $v))));
        $itemIdx = collect($headers)->search(fn ($h) => in_array($norm($h), self::ITEM_HEADERS, true));
        $qtyIdx = collect($headers)->search(fn ($h) => in_array($norm($h), self::QUANTITY_HEADERS, true));
        $rows = array_values(array_filter(array_slice($matrix, $headerIndex + 1), fn ($r) => array_filter($r, fn ($c) => trim((string) $c) !== '') !== []));

        if ($itemIdx !== false) {
            $parsed = array_map(fn ($r) => [
                'itemName' => trim((string) ($r[$itemIdx] ?? '')),
                'issuedQuantity' => $qtyIdx !== false ? self::number($r[$qtyIdx] ?? 0) : 0.0,
            ], $rows);
        } else {
            // Wide layout: item names across the header, quantities on the first row.
            $parsed = [];
            foreach ($headers as $i => $h) {
                $parsed[] = ['itemName' => $h, 'issuedQuantity' => self::number($rows[0][$i] ?? 0)];
            }
        }
        foreach ($parsed as $p) {
            if ($p['itemName'] === '' || ! is_finite($p['issuedQuantity']) || $p['issuedQuantity'] < 0) {
                throw new ApiException('Excel must contain valid item names and quantities.', 400);
            }
        }
        $parsed = array_map(fn ($p) => ['itemName' => $p['itemName'], 'issuedQuantity' => (int) $p['issuedQuantity']], $parsed);

        return DB::transaction(function () use ($admin, $subAdminId, $file, $parsed, $headers, $rows) {
            $inventory = FixedInventory::where('sub_admin_id', $subAdminId)->lockForUpdate()->first()
                ?? FixedInventory::create(['sub_admin_id' => $subAdminId]);

            $inventory->catalog = array_values(array_unique(array_column($parsed, 'itemName')));
            $this->applyIssued($inventory, $parsed, $admin, 'Updated from Excel', 'Issued from Excel');
            $inventory->uploaded_file_name = $file->getClientOriginalName();
            $inventory->uploaded_rows = array_map(
                fn ($r) => array_combine($headers, array_map(fn ($i) => $r[$i] ?? '', array_keys($headers))),
                $rows,
            );
            $inventory->save();

            $this->history->log($admin, [
                'actionType' => 'FIXED_INVENTORY_UPLOADED', 'targetType' => 'FixedInventory', 'targetId' => $inventory->id,
                'subAdminId' => $subAdminId, 'message' => "Fixed inventory uploaded for SubAdmin {$subAdminId}",
            ]);

            return $inventory->load('items.history');
        });
    }

    public function use(User $subAdmin, string $itemName, int $quantity, string $note = '', ?User $actor = null): FixedInventory
    {
        $actor ??= $subAdmin;

        return DB::transaction(function () use ($subAdmin, $itemName, $quantity, $note, $actor) {
            $inventory = FixedInventory::where('sub_admin_id', $subAdmin->id)->first();
            if (! $inventory) {
                throw new ApiException('Fixed Inventory has not been issued.', 404);
            }
            /** @var FixedInventoryItem|null $item */
            $item = $inventory->items()->whereRaw('LOWER(item_name) = ?', [mb_strtolower(trim($itemName))])->lockForUpdate()->first();
            if (! $item) {
                throw new ApiException('Fixed inventory item not found.', 404);
            }
            if ($item->disabled) {
                throw new ApiException("{$item->item_name} is disabled.", 400);
            }
            if ($item->used_quantity + $quantity > $item->issued_quantity) {
                throw new ApiException('Only '.($item->issued_quantity - $item->used_quantity)." units remain for {$item->item_name}.", 400);
            }
            $item->increment('used_quantity', $quantity);
            $item->history()->create(['action' => 'USED', 'quantity' => $quantity, 'changed_by' => $actor->id, 'changed_on' => now(), 'note' => $note]);

            $this->history->log($actor, [
                'actionType' => 'FIXED_INVENTORY_USED', 'targetType' => 'FixedInventory', 'targetId' => $inventory->id,
                'subAdminId' => $subAdmin->id,
                'message' => "{$quantity} {$item->item_name} used from Fixed Inventory",
            ]);

            return $inventory->load('items.history');
        });
    }

    /** @param list<array{itemName: string, issuedQuantity: int}> $items */
    private function applyIssued(FixedInventory $inventory, array $items, User $by, string $updateNote, string $issueNote): void
    {
        $existing = $inventory->items()->withTrashed()->lockForUpdate()->get()->keyBy(fn ($i) => mb_strtolower($i->item_name));
        foreach ($items as $item) {
            $current = $existing[mb_strtolower($item['itemName'])] ?? null;
            if ($current) {
                if ($item['issuedQuantity'] < $current->used_quantity) {
                    throw new ApiException("{$item['itemName']} cannot be reduced below used quantity ({$current->used_quantity}).", 400);
                }
                $current->forceFill(['issued_quantity' => $item['issuedQuantity'], 'deleted_at' => null])->save();
                $current->history()->create(['action' => 'UPDATED', 'quantity' => $item['issuedQuantity'], 'changed_by' => $by->id, 'changed_on' => now(), 'note' => $updateNote]);
            } else {
                $new = $inventory->items()->create(['item_name' => $item['itemName'], 'issued_quantity' => $item['issuedQuantity'], 'used_quantity' => 0]);
                $new->history()->create(['action' => 'ISSUED', 'quantity' => $item['issuedQuantity'], 'changed_by' => $by->id, 'changed_on' => now(), 'note' => $issueNote]);
                $existing[mb_strtolower($item['itemName'])] = $new;
            }
        }
    }

    private function assertSubAdmin(int $id): void
    {
        if (! User::ofRole(Role::SubAdmin)->whereKey($id)->exists()) {
            throw new ApiException('SubAdmin not found.', 404);
        }
    }

    private static function number(mixed $v): float
    {
        $v = str_replace(',', '', trim((string) $v));

        return $v === '' ? 0.0 : (is_numeric($v) ? (float) $v : NAN);
    }
}
