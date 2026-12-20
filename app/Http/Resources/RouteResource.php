<?php

namespace App\Http\Resources;

use App\Support\Json;
use App\Support\RouteValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RouteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'route' => RouteValue::present($this->route),
            'disabled' => (bool) $this->disabled,
            'deleted' => $this->deleted_at !== null,
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
