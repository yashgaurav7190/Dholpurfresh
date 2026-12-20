<?php

namespace App\Http\Resources;

use App\Models\MilkReport;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MilkReport
 */
class MilkReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'uploadedOn' => Json::iso($this->uploaded_on),
            'uploadedBy' => $this->uploaded_by,
            'docDate' => Json::date($this->doc_date),
            'shift' => $this->shift,
            'vlcUploaderCode' => $this->vlc_uploader_code,
            'vlcName' => $this->vlc_name,
            'milkWeightLtr' => $this->milk_weight_ltr,
            'fatPercentage' => $this->fat_percentage,
            'snfPercentage' => $this->snf_percentage,
            'edited' => (bool) $this->edited,
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                '_id' => $h->id,
                'docDate' => Json::date($h->doc_date),
                'shift' => $h->shift,
                'vlcUploaderCode' => $h->vlc_uploader_code,
                'vlcName' => $h->vlc_name,
                'milkWeightLtr' => $h->milk_weight_ltr,
                'fatPercentage' => $h->fat_percentage,
                'snfPercentage' => $h->snf_percentage,
                'editedOn' => Json::iso($h->edited_on),
            ])->all(), []),
            'disabled' => (bool) $this->disabled,
            'deleted' => $this->deleted_at !== null,
            'subAdmin' => $this->whenLoaded('uploader', fn () => $this->uploader?->name),
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
