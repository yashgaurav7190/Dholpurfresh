<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSubAdminRequest;
use App\Http\Requests\ImportUsersRequest;
use App\Http\Requests\SubAdmin\ToggleDisabledRequest;
use App\Http\Requests\SuperAdmin\StoreAdminRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserImportService;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Super Admin: Admin account management (new in the Laravel version).
 */
class AdminAccountController extends Controller
{
    public function __construct(private UserManagementService $users) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Admins fetched successfully.',
            'admins' => UserResource::collection(User::ofRole(Role::Admin, Role::SuperAdmin)->where('deleted', $this->wantsDeleted($request))->orderBy('id')->get()),
        ]);
    }

    public function store(StoreAdminRequest $request): JsonResponse
    {
        $data = $request->validated() + ['addressLine' => '', 'city' => '', 'state' => '', 'pincode' => ''];
        $data = array_map(fn ($v) => $v ?? '', $data);
        $admin = $this->users->onboard($request->user(), Role::Admin, $data);

        return response()->json(['message' => 'Admin created successfully.', 'admin' => new UserResource($admin)], 201);
    }

    /** POST admins/import — bulk create from a CSV / Excel sheet. */
    public function import(ImportUsersRequest $request, UserImportService $import): JsonResponse
    {
        return response()->json($import->import($request->user(), Role::Admin, $request->file('file')));
    }

    public function update(UpdateSubAdminRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageAdmin', $user);
        $admin = $this->users->update($request->user(), $user, collect($request->validated())->except(['zoneIds'])->all());

        return response()->json(['message' => 'Admin updated successfully.', 'admin' => new UserResource($admin)]);
    }

    public function toggle(ToggleDisabledRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageAdmin', $user);
        $this->users->setDisabled($request->user(), $user, $request->boolean('disabled'));

        return response()->json(['message' => 'Admin '.($request->boolean('disabled') ? 'disabled' : 'enabled').' successfully.']);
    }
}
