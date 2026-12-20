<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubAdmin\ToggleDisabledRequest;
use App\Models\User;
use App\Services\RecordStateService;
use App\Services\UserManagementService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/records/{type}/{id}: enable/disable, soft delete and restore for every
 * section (types and permissions: RecordStateService::TYPES). Admins may act
 * on any record, Sub Admins only on their own; only Admins can restore.
 */
class RecordStateController extends Controller
{
    private const USER_TYPES = [
        'admins' => [Role::Admin, 'manageAdmin'],
        'sub-admins' => [Role::SubAdmin, 'manageSubAdmin'],
        'supervisors' => [Role::Supervisor, 'manageSupervisor'],
        'vendors' => [Role::Vendor, 'manageVendor'],
    ];

    public function __construct(private RecordStateService $records, private UserManagementService $users) {}

    public function toggle(ToggleDisabledRequest $request, int $id, string $type): JsonResponse
    {
        $disabled = $request->boolean('disabled');
        isset(self::USER_TYPES[$type])
            ? $this->users->setDisabled($request->user(), $this->account($type, $id), $disabled)
            : $this->records->setDisabled($request->user(), $this->record($request, $type, $id), $disabled);

        return $this->done($type, $disabled ? 'disabled' : 'enabled');
    }

    public function destroy(Request $request, int $id, string $type): JsonResponse
    {
        isset(self::USER_TYPES[$type])
            ? $this->users->softDelete($request->user(), $this->account($type, $id))
            : $this->records->delete($request->user(), $this->record($request, $type, $id));

        return $this->done($type, 'deleted');
    }

    public function restore(Request $request, int $id, string $type): JsonResponse
    {
        abort_unless($request->user()->role->isAdminLike(), 403, 'Only an Admin can restore deleted records.');
        if (isset(self::USER_TYPES[$type])) {
            $user = User::ofRole(self::USER_TYPES[$type][0])->where('deleted', true)->findOrFail($id);
            $this->authorize('restore', $user);
            $this->users->restore($request->user(), $user);
        } else {
            $this->records->restore($request->user(), $this->record($request, $type, $id, deleted: true));
        }

        return $this->done($type, 'restored');
    }

    private function account(string $type, int $id): User
    {
        [$role, $ability] = self::USER_TYPES[$type];
        $user = User::ofRole($role)->findOrFail($id);
        $this->authorize($ability, $user);

        return $user;
    }

    private function record(Request $request, string $type, int $id, bool $deleted = false): Model
    {
        $model = RecordStateService::TYPES[$type][1];
        $record = $deleted ? $model::onlyTrashed()->findOrFail($id) : $model::findOrFail($id);
        $actor = $request->user();
        abort_unless($actor->role->isAdminLike() || $this->records->ownerId($record) === $actor->id, 404, 'Record not found.');

        return $record;
    }

    private function done(string $type, string $verb): JsonResponse
    {
        return response()->json(['message' => RecordStateService::TYPES[$type][2]." {$verb} successfully."]);
    }
}
