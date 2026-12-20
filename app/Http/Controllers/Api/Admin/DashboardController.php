<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\CollectionRoute;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // One grouped query instead of nine counts.
        $rows = User::query()
            ->selectRaw('role, COUNT(*) AS total, SUM(disabled = 0) AS active, SUM(disabled = 1) AS inactive')
            ->whereIn('role', [Role::SubAdmin->value, Role::Supervisor->value, Role::Vendor->value])
            ->where('deleted', false)->groupBy('role')->get()->keyBy(fn ($r) => $r->getRawOriginal('role'));

        $counts = fn (Role $role) => [
            'total' => (int) ($rows[$role->value]->total ?? 0),
            'active' => (int) ($rows[$role->value]->active ?? 0),
            'inactive' => (int) ($rows[$role->value]->inactive ?? 0),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Dashboard details fetched successfully.',
            'users' => [
                'subAdmin' => $counts(Role::SubAdmin),
                'supervisor' => $counts(Role::Supervisor),
                'vendor' => $counts(Role::Vendor),
            ],
            'allRoutesCount' => CollectionRoute::count(),
        ]);
    }
}
