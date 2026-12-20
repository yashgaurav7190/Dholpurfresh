<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportUsersRequest;
use App\Http\Requests\SubAdmin\OnboardSupervisorRequest;
use App\Http\Requests\SubAdmin\OnboardVendorRequest;
use App\Http\Requests\SubAdmin\ToggleDisabledRequest;
use App\Http\Requests\SubAdmin\UpdateSupervisorRequest;
use App\Http\Requests\SubAdmin\UpdateVendorRequest;
use App\Http\Resources\RouteResource;
use App\Http\Resources\UserResource;
use App\Models\CollectionRoute;
use App\Models\SupervisorRoute;
use App\Models\User;
use App\Services\UserImportService;
use App\Services\UserManagementService;
use App\Support\RouteValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A SubAdmin's vendors and supervisors, plus the routes they use.
 */
class TeamController extends Controller
{
    public function __construct(private UserManagementService $users) {}

    public function vendors(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Vendors fetched successfully.',
            'vendors' => UserResource::collection($this->team($request, Role::Vendor)->with('assignedSupervisor')->orderBy('id')->get()),
        ]);
    }

    public function onboardVendor(OnboardVendorRequest $request): JsonResponse
    {
        $vendor = $this->users->onboard($request->user(), Role::Vendor, $request->validated(), owner: $this->subAdmin($request));

        return response()->json(['message' => 'Vendor onboarded successfully.', 'subAdmin' => new UserResource($vendor)], 201);
    }

    /** POST import-vendors — bulk onboarding (onboarded by this Sub Admin). */
    public function importVendors(ImportUsersRequest $request, UserImportService $import): JsonResponse
    {
        return response()->json($import->import($request->user(), Role::Vendor, $request->file('file'), $this->subAdmin($request)));
    }

    public function updateVendor(UpdateVendorRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageVendor', $user);
        $vendor = $this->users->update($request->user(), $user, $request->validated());

        return response()->json(['message' => 'Vendor updated successfully.', 'vendor' => new UserResource($vendor)]);
    }

    public function toggleVendor(ToggleDisabledRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageVendor', $user);
        $disabled = $request->boolean('disabled');
        $this->users->setDisabled($request->user(), $user, $disabled);

        return response()->json(['message' => 'Vendor '.($disabled ? 'disabled' : 'enabled').' successfully.']);
    }

    public function enableVendor(Request $request, User $user): JsonResponse
    {
        $this->authorize('manageVendor', $user);
        $this->users->setDisabled($request->user(), $user, false);

        return response()->json(['message' => 'Vendor enabled successfully.']);
    }

    public function supervisors(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Supervisor fetched successfully.',
            'supervisors' => UserResource::collection(
                $this->team($request, Role::Supervisor)
                    ->with('supervisorRoutes')->orderBy('id')->get(),
            ),
        ]);
    }

    public function onboardSupervisor(OnboardSupervisorRequest $request): JsonResponse
    {
        $routes = collect($request->input('routes', []))
            ->filter(fn ($r) => (is_string($r) || is_numeric($r)) && trim((string) $r) !== '')
            ->map(fn ($r) => RouteValue::normalize($r))->values()->all();
        $supervisor = $this->users->onboard($request->user(), Role::Supervisor, $request->validated(), $routes, $this->subAdmin($request));

        return response()->json(['message' => 'Supervisor onboarded successfully.', 'subAdmin' => new UserResource($supervisor)], 201);
    }

    /** POST import-supervisors — bulk onboarding (onboarded by this Sub Admin). */
    public function importSupervisors(ImportUsersRequest $request, UserImportService $import): JsonResponse
    {
        return response()->json($import->import($request->user(), Role::Supervisor, $request->file('file'), $this->subAdmin($request)));
    }

    public function updateSupervisor(UpdateSupervisorRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageSupervisor', $user);
        $routes = $request->has('supervisorRoutes')
            ? array_map([RouteValue::class, 'normalize'], $request->input('supervisorRoutes'))
            : null;
        $supervisor = $this->users->update($request->user(), $user, collect($request->validated())->except('supervisorRoutes')->all(), $routes);

        return response()->json(['message' => 'Supervisor updated successfully.', 'supervisor' => new UserResource($supervisor)]);
    }

    public function toggleSupervisor(ToggleDisabledRequest $request, User $user): JsonResponse
    {
        $this->authorize('manageSupervisor', $user);
        $disabled = $request->boolean('disabled');
        $this->users->setDisabled($request->user(), $user, $disabled);

        return response()->json(['message' => 'Supervisor '.($disabled ? 'disabled' : 'enabled').' successfully.']);
    }

    public function deleteVendor(Request $request, User $user): JsonResponse
    {
        $this->authorize('manageVendor', $user);
        $this->users->softDelete($request->user(), $user);

        return response()->json(['message' => 'Vendor deleted successfully.']);
    }

    public function deleteSupervisor(Request $request, User $user): JsonResponse
    {
        $this->authorize('manageSupervisor', $user);
        $this->users->softDelete($request->user(), $user);

        return response()->json(['message' => 'Supervisor deleted successfully.']);
    }

    public function routes(): JsonResponse
    {
        $routes = CollectionRoute::all();
        $order = array_flip(RouteValue::sort($routes->pluck('route')->all()));

        return response()->json([
            'message' => 'Routes fetched successfully.',
            'routes' => RouteResource::collection($routes->sortBy(fn ($r) => $order[$r->route])->values()),
        ]);
    }

    /** Routes used by own vendors and supervisors. */
    public function assignedRoutes(Request $request): JsonResponse
    {
        $me = $this->subAdmin($request)->id;
        $values = User::ofRole(Role::Vendor)->onboardedBy($me)->where('deleted', false)->whereNotNull('route')->where('route', '!=', '')->pluck('route')
            ->merge(SupervisorRoute::whereHas('user', fn ($q) => $q->where('role', Role::Supervisor->value)->where('onboarded_by', $me))->pluck('route'))
            ->unique()->values()->all();

        return response()->json([
            'message' => 'Assigned routes fetched successfully.',
            'routes' => array_map(fn ($r) => ['_id' => $r, 'route' => RouteValue::present($r)], RouteValue::sort($values)),
        ]);
    }

    /** GET search-vendors — any vendor, so assets can be managed for any VLC. */
    public function searchVendors(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $limit = min(max((int) $request->query('limit', 10), 1), 50);
        $vendors = User::ofRole(Role::Vendor)->where('deleted', false)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('vendor_id', 'like', $like)->orWhere('name', 'like', $like));
            })
            ->orderBy('vendor_id')->limit($limit)->get(['id', 'vendor_id', 'name']);

        return response()->json([
            'message' => 'Vendors fetched successfully.',
            'data' => $vendors->map(fn ($v) => ['_id' => $v->id, 'vendorId' => $v->vendor_id, 'name' => $v->name]),
        ]);
    }

    /** Own team; an Admin sees the chosen Sub Admin's team, or everyone. */
    private function team(Request $request, Role $role): Builder
    {
        $subAdmin = $this->subAdminOrAll($request);

        return User::ofRole($role)->where('deleted', false)->when($subAdmin, fn (Builder $q) => $q->onboardedBy($subAdmin->id));
    }
}
