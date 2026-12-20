<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminOnboardSupervisorRequest;
use App\Http\Requests\Admin\AdminOnboardVendorRequest;
use App\Http\Requests\Admin\ImportTeamRequest;
use App\Http\Resources\RouteResource;
use App\Http\Resources\UserResource;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Services\UserImportService;
use App\Services\UserManagementService;
use App\Support\RouteValue;
use Illuminate\Http\JsonResponse;

/**
 * Admin / Super Admin onboarding of Vendors and Supervisors on behalf of a
 * Sub Admin (new in the Laravel version). The chosen Sub Admin becomes the
 * owner (onboarded_by), exactly as if they had onboarded the account.
 */
class TeamOnboardingController extends Controller
{
    public function __construct(private UserManagementService $users) {}

    /** GET team-onboarding-options — Sub Admins, their supervisors, and the master routes. */
    public function options(): JsonResponse
    {
        $routes = CollectionRoute::enabled()->get();
        $order = array_flip(RouteValue::sort($routes->pluck('route')->all()));

        return response()->json([
            'message' => 'Onboarding options fetched successfully.',
            'subAdmins' => User::ofRole(Role::SubAdmin)->where('deleted', false)->where('disabled', false)
                ->with('zones')->orderBy('name')->get()
                ->map(fn (User $u) => ['_id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'zone' => $u->zoneNames()])->values(),
            'supervisors' => User::ofRole(Role::Supervisor)->where('deleted', false)->where('disabled', false)
                ->with('supervisorRoutes')->orderBy('name')->get()
                ->map(fn (User $u) => [
                    '_id' => $u->id, 'name' => $u->name, 'supervisorId' => $u->supervisor_id, 'onboardedBy' => $u->onboarded_by,
                    'supervisorRoutes' => array_map([RouteValue::class, 'present'], $u->supervisorRouteValues()),
                ])->values(),
            'routes' => RouteResource::collection($routes->sortBy(fn ($r) => $order[$r->route])->values()),
        ]);
    }

    public function onboardVendor(AdminOnboardVendorRequest $request): JsonResponse
    {
        $owner = $this->activeSubAdmin($request->integer('subAdminId'));
        $data = collect($request->validated())->except('subAdminId')->all();
        $vendor = $this->users->onboard($request->user(), Role::Vendor, $data, [], $owner);

        return response()->json([
            'message' => "Vendor onboarded successfully under Sub Admin {$owner->name}.",
            'vendor' => new UserResource($vendor),
        ], 201);
    }

    public function onboardSupervisor(AdminOnboardSupervisorRequest $request): JsonResponse
    {
        $owner = $this->activeSubAdmin($request->integer('subAdminId'));
        $routes = collect($request->input('routes', []))
            ->filter(fn ($r) => (is_string($r) || is_numeric($r)) && trim((string) $r) !== '')
            ->map(fn ($r) => RouteValue::normalize($r))->values()->all();
        $data = collect($request->validated())->except(['subAdminId', 'routes'])->all();
        $supervisor = $this->users->onboard($request->user(), Role::Supervisor, $data, $routes, $owner);

        return response()->json([
            'message' => "Supervisor onboarded successfully under Sub Admin {$owner->name}.",
            'supervisor' => new UserResource($supervisor),
        ], 201);
    }

    public function importVendors(ImportTeamRequest $request, UserImportService $import): JsonResponse
    {
        return response()->json($import->import($request->user(), Role::Vendor, $request->file('file'), $this->optionalSubAdmin($request), true));
    }

    public function importSupervisors(ImportTeamRequest $request, UserImportService $import): JsonResponse
    {
        return response()->json($import->import($request->user(), Role::Supervisor, $request->file('file'), $this->optionalSubAdmin($request), true));
    }

    private function optionalSubAdmin(ImportTeamRequest $request): ?User
    {
        return $request->filled('subAdminId') ? $this->activeSubAdmin($request->integer('subAdminId')) : null;
    }

    private function activeSubAdmin(int $id): User
    {
        $owner = User::ofRole(Role::SubAdmin)->where('deleted', false)->find($id);
        if ($owner === null) {
            throw new ApiException('Sub Admin not found.', 404);
        }
        if ($owner->disabled) {
            throw new ApiException('This Sub Admin is disabled. Enable them or choose another Sub Admin.', 400);
        }

        return $owner;
    }
}
