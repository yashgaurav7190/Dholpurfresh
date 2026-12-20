<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OnboardSubAdminRequest;
use App\Http\Requests\Admin\UpdateSubAdminRequest;
use App\Http\Requests\ImportUsersRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserImportService;
use App\Services\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * SubAdmin management and the organisation-wide user lists (tree formation).
 */
class UserDirectoryController extends Controller
{
    public function __construct(private UserManagementService $users) {}

    public function subAdmins(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Sub Admins fetched successfully.',
            'subadmins' => UserResource::collection(User::ofRole(Role::SubAdmin)->where('deleted', $this->wantsDeleted($request))->with('zones')->orderBy('id')->get()),
        ]);
    }

    public function supervisors(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Supervisor fetched successfully.',
            // Key kept as "vendors": that is what the Node API returned.
            'vendors' => UserResource::collection($this->withVendorCounts(
                User::ofRole(Role::Supervisor)->where('deleted', $this->wantsDeleted($request))->with(['supervisorRoutes', 'onboardedBy.zones'])->orderBy('id')->get(),
            )),
        ]);
    }

    public function vendors(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Vendors fetched successfully.',
            'vendors' => UserResource::collection($this->withCoveringSupervisors(
                User::ofRole(Role::Vendor)->where('deleted', $this->wantsDeleted($request))->with(['onboardedBy.zones', 'assignedSupervisor'])->orderBy('id')->get(),
            )),
        ]);
    }

    /**
     * Active supervisors indexed by "subAdminId|route": the Sub Admin ↔
     * Supervisor ↔ Vendor relation (a supervisor sees the vendors of their
     * own Sub Admin on their assigned routes).
     *
     * @return array<string, list<User>>
     */
    private function coverageIndex(): array
    {
        $index = [];
        $supervisors = User::ofRole(Role::Supervisor)->where('deleted', false)->with('supervisorRoutes')->orderBy('name')->get();
        foreach ($supervisors as $supervisor) {
            foreach ($supervisor->supervisorRoutes as $route) {
                $index[$supervisor->onboarded_by.'|'.$route->route][] = $supervisor;
            }
        }

        return $index;
    }

    /** @param Collection<int, User> $vendors */
    private function withCoveringSupervisors($vendors)
    {
        $index = $this->coverageIndex();

        return $vendors->each(fn (User $v) => $v->setRelation(
            'coveringSupervisors',
            // Vendors not linked to a supervisor yet are still seen by route.
            collect($v->assignedSupervisor ? [$v->assignedSupervisor] : ($index[$v->onboarded_by.'|'.$v->route] ?? [])),
        ));
    }

    /** @param Collection<int, User> $supervisors */
    private function withVendorCounts($supervisors)
    {
        $linked = User::ofRole(Role::Vendor)->where('deleted', false)->whereNotNull('supervisor_user_id')
            ->selectRaw('supervisor_user_id, count(*) as n')->groupBy('supervisor_user_id')->pluck('n', 'supervisor_user_id');
        $counts = User::ofRole(Role::Vendor)->where('deleted', false)->whereNull('supervisor_user_id')
            ->selectRaw('onboarded_by, route, count(*) as n')->groupBy('onboarded_by', 'route')->get()
            ->mapWithKeys(fn ($r) => [$r->onboarded_by.'|'.$r->route => (int) $r->n]);

        return $supervisors->each(fn (User $s) => $s->setAttribute(
            'vendorCount',
            (int) ($linked[$s->id] ?? 0) + $s->supervisorRoutes->sum(fn ($r) => $counts[$s->onboarded_by.'|'.$r->route] ?? 0),
        ));
    }

    public function onboardSubAdmin(OnboardSubAdminRequest $request): JsonResponse
    {
        $user = $this->users->onboard($request->user(), Role::SubAdmin, $request->validated());

        return response()->json([
            'message' => 'Sub-admin onboarded successfully. They can sign in with an emailed OTP.',
            'subAdmin' => new UserResource($user),
        ], 201);
    }

    /** POST import-sub-admins — bulk onboarding from a CSV / Excel sheet. */
    public function importSubAdmins(ImportUsersRequest $request, UserImportService $import): JsonResponse
    {
        return response()->json($import->import($request->user(), Role::SubAdmin, $request->file('file')));
    }

    public function updateSubAdmin(UpdateSubAdminRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageSubAdmin', $user);
        if ($request->validated() === []) {
            return response()->json(['message' => 'Provide at least one field to update.'], 400);
        }
        $user = $this->users->update($request->user(), $user, $request->validated());

        return response()->json(['message' => 'Sub-admin updated successfully.', 'subAdmin' => new UserResource($user)]);
    }
}
