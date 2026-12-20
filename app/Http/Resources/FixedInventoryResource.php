<?php

namespace App\Http\Resources;

use App\Models\FixedInventory;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FixedInventory
 */
class FixedInventoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'subAdminId' => $this->sub_admin_id,
            'items' => $this->items->map(fn ($item) => [
                '_id' => $item->id,
                'itemName' => $item->item_name,
                'issuedQuantity' => $item->issued_quantity,
                'usedQuantity' => $item->used_quantity,
                'disabled' => (bool) $item->disabled,
                'deleted' => $item->deleted_at !== null,
                'history' => $item->history->map(fn ($h) => [
                    '_id' => $h->id,
                    'action' => $h->action,
                    'quantity' => $h->quantity,
                    'changedBy' => $h->changed_by,
                    'changedOn' => Json::iso($h->changed_on),
                    'note' => $h->note,
                ])->all(),
            ])->all(),
            'uploadedFileName' => $this->uploaded_file_name,
            'uploadedRows' => $this->uploaded_rows ?? [],
            'catalog' => $this->catalog ?? [],
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
