<?php

namespace App\Http\Resources;

use App\Models\SalesReport;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalesReport
 */
class SalesReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'uploadedOn' => Json::iso($this->uploaded_on),
            'uploadedBy' => $this->uploaded_by,
            'itemCode' => $this->item_code,
            'itemName' => $this->item_name,
            'vlcUploaderCode' => $this->vlc_uploader_code,
            'quantity' => $this->quantity,
            'docDate' => Json::date($this->doc_date),
            'edited' => (bool) $this->edited,
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                '_id' => $h->id,
                'itemCode' => $h->item_code,
                'itemName' => $h->item_name,
                'vlcUploaderCode' => $h->vlc_uploader_code,
                'quantity' => $h->quantity,
                'docDate' => Json::date($h->doc_date),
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
