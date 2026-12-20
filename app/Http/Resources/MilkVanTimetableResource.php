<?php

namespace App\Http\Resources;

use App\Models\MilkVanTimetable;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MilkVanTimetable
 */
class MilkVanTimetableResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'subAdminId' => $this->sub_admin_id,
            'originalFileName' => $this->original_file_name,
            'sheetName' => $this->sheet_name,
            'columns' => $this->columns ?? [],
            'rows' => $this->rows->map(fn ($row) => [
                '_id' => $row->id, 'disabled' => (bool) $row->disabled, 'deleted' => $row->deleted_at !== null, 'routeNumber' => $row->route_number,
            ] + ($row->data ?? []))->all(),
            'uploadedAt' => Json::iso($this->uploaded_at),
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
