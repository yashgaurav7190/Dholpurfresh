<?php

namespace App\Http\Resources;

use App\Models\History;
use App\Support\Json;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin History
 */
class HistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            '_id' => $this->id,
            'actorId' => $this->actor_id,
            'actorRole' => $this->actor_role,
            'actionType' => $this->action_type,
            'targetType' => $this->target_type,
            'targetId' => $this->target_id,
            'details' => $this->details,
            'before' => $this->before,
            'after' => $this->after,
            'message' => $this->message,
            'subAdminId' => $this->sub_admin_id,
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];
    }
}
