<?php

namespace App\Http\Resources;

use App\Support\AssetFields;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Issued assets (to a SubAdmin) and used assets (handed out by a SubAdmin)
 * share the same shape.
 */
class AssetQuantitiesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'uploadedOn' => Json::iso($this->uploaded_on),
            'uploadedBy' => $this->uploaded_by,
            'subAdminId' => $this->relationLoaded('subAdmin') && $this->subAdmin
                ? [
                    'name' => $this->subAdmin->name,
                    'nickName' => $this->subAdmin->nick_name,
                    'email' => $this->subAdmin->email,
                    'phoneNo' => $this->subAdmin->phone_no,
                ]
                : $this->sub_admin_id,
            ...AssetFields::fromModel($this->resource),
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                '_id' => $h->id,
                ...array_map(fn ($v) => $v === null ? '-' : (string) $v, AssetFields::fromModel($h, nullable: true)),
                'changedOn' => Json::iso($h->changed_on),
            ])->all(), []),
            'disabled' => (bool) $this->disabled,
            'deleted' => $this->deleted_at !== null,
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
