<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\User;
use App\Support\Json;
use App\Support\RouteValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            '_id' => $this->id,
            'id' => $this->id,
            'uniqueId' => $this->unique_id,
            'name' => $this->name,
            'nickName' => $this->nick_name,
            'email' => $this->email,
            'phoneNo' => $this->phone_no,
            'role' => $this->role->value,
            'vendorId' => $this->vendor_id,
            'supervisorId' => $this->supervisor_id,
            'zone' => $this->zoneNames(),
            'route' => RouteValue::present($this->route),
            'address' => [
                'addressLine' => $this->address_line,
                'city' => $this->city,
                'state' => $this->state,
                'pincode' => $this->pincode,
            ],
            'onboardedBy' => $this->onboarded_by,
            'disabled' => (bool) $this->disabled,
            'deleted' => (bool) $this->deleted,
            'lastLogin' => Json::iso($this->last_login_at),
            'createdAt' => Json::iso($this->created_at),
            'updatedAt' => Json::iso($this->updated_at),
        ];

        if ($this->role === Role::SubAdmin) {
            $data['zones'] = $this->zones->map(fn ($z) => ['_id' => $z->id, 'name' => $z->name])->values()->all();
        }
        if ($this->role === Role::Vendor) {
            $data['assignedSupervisorId'] = $this->supervisor_user_id;
            if ($this->relationLoaded('assignedSupervisor')) {
                $supervisor = $this->assignedSupervisor;
                $data['assignedSupervisor'] = $supervisor === null ? null : [
                    '_id' => $supervisor->id, 'name' => $supervisor->name, 'supervisorId' => $supervisor->supervisor_id,
                ];
            }
        }
        if ($this->relationLoaded('supervisorRoutes')) {
            $data['supervisorRoutes'] = $this->supervisorRoutes
                ->map(fn ($r) => RouteValue::present($r->route))->values()->all();
        }

        // Admin lists: the owning Sub Admin, and for vendors the supervisors who see them.
        if ($this->relationLoaded('onboardedBy')) {
            $owner = $this->onboardedBy;
            $data['subAdmin'] = $owner === null ? null : [
                '_id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email, 'zone' => $owner->zoneNames(),
            ];
        }
        if ($this->relationLoaded('coveringSupervisors')) {
            $data['supervisors'] = $this->getRelation('coveringSupervisors')
                ->map(fn ($s) => ['_id' => $s->id, 'name' => $s->name, 'supervisorId' => $s->supervisor_id])->values()->all();
        }
        if (array_key_exists('vendorCount', $this->resource->getAttributes())) {
            $data['vendorCount'] = (int) $this->resource->getAttribute('vendorCount');
        }

        foreach (['totalMilkQuantity', 'avgSNF', 'avgFAT'] as $stat) {
            if (array_key_exists($stat, $this->resource->getAttributes())) {
                $data[$stat] = (float) $this->resource->getAttribute($stat);
            }
        }

        return $data;
    }
}
