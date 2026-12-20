<?php

namespace App\Http\Resources;

use App\Models\AssetsReport;
use App\Support\AssetFields;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AssetsReport
 */
class AssetsReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'uploadedOn' => Json::iso($this->uploaded_on),
            'uploadedBy' => $this->uploaded_by,
            'vlcCode' => $this->vlc_code,
            'rtNo' => $this->rt_no,
            'vlcName' => $this->vlc_name,
            ...AssetFields::fromModel($this->resource),
            'remark' => (string) $this->remark,
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                '_id' => $h->id,
                'vlcName' => $h->vlc_name ?? '-',
                ...array_map(fn ($v) => $v === null ? '-' : (string) $v, AssetFields::fromModel($h, nullable: true)),
                'remark' => $h->remark ?? '-',
                'changedOn' => Json::iso($h->changed_on),
            ])->all(), []),
            'disabled' => (bool) $this->disabled,
            'deleted' => $this->deleted_at !== null,
            'subAdmin' => $this->whenLoaded('uploader', fn () => $this->uploader?->name),
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
