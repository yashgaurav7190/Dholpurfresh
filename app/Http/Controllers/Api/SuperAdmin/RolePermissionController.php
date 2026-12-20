<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdateRolePermissionsRequest;
use App\Services\HistoryLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Super Admin: view and change the permissions each role holds.
 */
class RolePermissionController extends Controller
{
    public function __construct(private HistoryLogger $history) {}

    public function index(): JsonResponse
    {
        $roles = Role::with('permissions')->where('guard_name', 'web')->get()
            ->sortBy(fn ($r) => array_search($r->name, array_column(RoleEnum::cases(), 'value')))
            ->map(fn ($r) => ['name' => $r->name, 'permissions' => $r->permissions->pluck('name')->sort()->values()])
            ->values();

        return response()->json([
            'roles' => $roles,
            'permissions' => collect(Permissions::ALL)->map(fn ($label, $name) => ['name' => $name, 'label' => $label])->values(),
            'locked' => [RoleEnum::SuperAdmin->value => Permissions::locked()],
        ]);
    }

    public function update(UpdateRolePermissionsRequest $request, string $role): JsonResponse
    {
        $model = Role::where('name', $role)->where('guard_name', 'web')->firstOrFail();
        $permissions = $request->input('permissions');
        if ($role === RoleEnum::SuperAdmin->value) {
            $permissions = array_values(array_unique([...$permissions, ...Permissions::locked()]));
        }
        $before = $model->permissions->pluck('name')->all();
        $model->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->history->log($request->user(), [
            'actionType' => 'UPDATE', 'targetType' => 'Role', 'targetId' => $model->id,
            'before' => $before, 'after' => $permissions,
            'message' => "Permissions of role {$role} updated.",
        ]);

        return response()->json(['message' => "Permissions for {$role} updated.", 'permissions' => $permissions]);
    }
}
