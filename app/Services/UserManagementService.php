<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Models\Zone;
use App\Support\RouteValue;
use Illuminate\Support\Facades\DB;

/**
 * Onboarding and editing of Admin, SubAdmin, Supervisor and Vendor accounts.
 * Request shape validation lives in the FormRequests; the uniqueness and
 * ownership rules from the Node controllers live here.
 */
class UserManagementService
{
    public function __construct(private HistoryLogger $history) {}

    /**
     * Vendors and Supervisors belong to a SubAdmin ($owner, default: the
     * actor). Admins onboarding on behalf of a SubAdmin pass that SubAdmin.
     */
    public function onboard(User $actor, Role $role, array $data, array $routes = [], ?User $owner = null): User
    {
        $email = strtolower(trim($data['email']));
        if ($existing = User::where('email', $email)->first()) {
            throw new ApiException('A User with this email already exists.'.$this->deletedHint($existing), 409);
        }
        if ($role === Role::Vendor && $existing = User::where('vendor_id', $data['vendorId'])->first()) {
            throw new ApiException('Vendor with this vendor ID already exists.'.$this->deletedHint($existing), 409);
        }
        if ($role === Role::Supervisor && $existing = User::where('supervisor_id', $data['supervisorId'])->first()) {
            throw new ApiException('Supervisor with this Supervisor ID already exists.'.$this->deletedHint($existing), 409);
        }
        if ($role === Role::SubAdmin && ($data['zoneIds'] ?? []) === []) {
            throw new ApiException('A Sub Admin must have at least one zone.', 400);
        }
        if ($role === Role::SubAdmin) {
            $this->assertZonesUsable($data['zoneIds']);
        }
        $owner ??= $actor;

        if ($role === Role::Vendor) {
            $this->assertRoutesExist([$data['route']], 'This route does not exist yet. Please add it in Manage Routes first.');
            $this->assertSupervisorFits((int) $data['assignedSupervisorId'], $owner->id, $data['route']);
        }
        if ($role === Role::Supervisor) {
            $this->assertUnique($routes);
            if ($routes !== []) {
                $this->assertRoutesExist($routes);
            }
        }

        return DB::transaction(function () use ($actor, $role, $data, $email, $routes, $owner) {
            $user = new User([
                'name' => trim($data['name']),
                'nick_name' => isset($data['nickName']) ? trim($data['nickName']) : null,
                'email' => $email,
                'phone_no' => trim($data['phoneNumber']),
                'vendor_id' => $role === Role::Vendor ? $data['vendorId'] : null,
                'supervisor_id' => $role === Role::Supervisor ? $data['supervisorId'] : null,
                'route' => $role === Role::Vendor ? RouteValue::normalize($data['route']) : null,
                'address_line' => trim($data['addressLine']),
                'city' => trim($data['city']),
                'state' => trim($data['state']),
                'pincode' => trim($data['pincode']),
            ]);
            $user->role = $role;
            if (in_array($role, [Role::Vendor, Role::Supervisor], true)) {
                $user->onboarded_by = $owner->id;
            }
            if ($role === Role::Vendor) {
                $user->supervisor_user_id = (int) $data['assignedSupervisorId'];
            }
            $user->save();

            if ($role === Role::SubAdmin) {
                $user->zones()->sync($data['zoneIds']);
            }

            if ($role === Role::Supervisor) {
                $this->syncSupervisorRoutes($user, $routes);
            }

            $this->history->log($actor, [
                'actionType' => 'CREATE',
                'targetType' => $role->value,
                'targetId' => $user->id,
                'message' => match ($role) {
                    Role::SubAdmin => 'New sub-admin onboarded.',
                    Role::Admin => 'New admin onboarded.',
                    default => "{$role->value} {$user->name} onboarded by {$actor->role->value}",
                },
                'details' => array_filter([
                    'uniqueId' => $user->unique_id,
                    'email' => $user->email,
                    'vendorId' => $user->vendor_id,
                    'supervisorId' => $user->supervisor_id,
                    'zone' => $user->zoneNames(),
                    'supervisor' => $user->assignedSupervisor?->supervisor_id,
                    'subAdmin' => $owner->isNot($actor) ? $owner->email : null,
                ]),
            ]);

            return $user->load(['supervisorRoutes', 'assignedSupervisor']);
        });
    }

    /**
     * Apply a partial update. $data keys use the API names
     * (name, nickName, email, phoneNo, vendorId, supervisorId, zoneIds, route,
     * assignedSupervisorId, address{...} or flat addressLine/city/state/pincode).
     */
    public function update(User $actor, User $user, array $data, ?array $routes = null): User
    {
        if (isset($data['email'])) {
            $email = strtolower(trim($data['email']));
            if (User::where('email', $email)->whereKeyNot($user->id)->exists()) {
                throw new ApiException("Email \"{$email}\" is already assigned to another user.", 400);
            }
            $data['email'] = $email;
        }
        if (isset($data['vendorId']) && User::where('vendor_id', $data['vendorId'])->whereKeyNot($user->id)->exists()) {
            throw new ApiException("Vendor ID \"{$data['vendorId']}\" is already assigned to another vendor.", 400);
        }
        if (isset($data['supervisorId']) && User::where('supervisor_id', $data['supervisorId'])->whereKeyNot($user->id)->exists()) {
            throw new ApiException('A supervisor with this Supervisor ID already exists.', 400);
        }
        if (isset($data['zoneIds']) && $data['zoneIds'] === []) {
            throw new ApiException('A Sub Admin must have at least one zone.', 400);
        }
        if (isset($data['zoneIds']) && $user->role === Role::SubAdmin) {
            $this->assertZonesUsable($data['zoneIds'], $user->zones()->pluck('zones.id')->all());
        }
        if (isset($data['route'])) {
            $this->assertRoutesExist([$data['route']], "Route \"{$data['route']}\" does not exist in the master route schema.", [$user->route]);
        }
        if ($user->role === Role::Vendor) {
            // Null means "not sent": a vendor can be moved, not taken out of the tree.
            $supervisorId = isset($data['assignedSupervisorId']) ? (int) $data['assignedSupervisorId'] : $user->supervisor_user_id;
            $route = isset($data['route']) ? RouteValue::normalize($data['route']) : $user->route;
            if ($supervisorId !== null && ($supervisorId !== $user->supervisor_user_id || $route !== $user->route)) {
                $this->assertSupervisorFits($supervisorId, $user->onboarded_by, $route);
            }
        }
        if ($routes !== null) {
            $this->assertUnique($routes);
            if ($routes !== []) {
                $this->assertRoutesExist($routes, keep: $user->supervisorRouteValues());
            }
            $this->assertVendorRoutesKept($user, $routes);
        }

        return DB::transaction(function () use ($actor, $user, $data, $routes) {
            $before = $this->snapshot($user);

            $map = [
                'name' => 'name', 'nickName' => 'nick_name', 'email' => 'email', 'phoneNo' => 'phone_no',
                'vendorId' => 'vendor_id', 'supervisorId' => 'supervisor_id',
                'addressLine' => 'address_line', 'city' => 'city', 'state' => 'state', 'pincode' => 'pincode',
            ];
            foreach ($map as $key => $column) {
                if (array_key_exists($key, $data) && $data[$key] !== null) {
                    $user->{$column} = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
                }
            }
            foreach (['addressLine' => 'address_line', 'city' => 'city', 'state' => 'state', 'pincode' => 'pincode'] as $key => $column) {
                if (isset($data['address'][$key])) {
                    $user->{$column} = trim((string) $data['address'][$key]);
                }
            }
            if (isset($data['route'])) {
                $user->route = RouteValue::normalize($data['route']);
            }
            if ($user->role === Role::Vendor && isset($data['assignedSupervisorId'])) {
                $user->supervisor_user_id = (int) $data['assignedSupervisorId'];
            }
            $user->save();

            if ($user->role === Role::SubAdmin && isset($data['zoneIds'])) {
                $user->zones()->sync($data['zoneIds']);
                $user->unsetRelation('zones');
            }

            if ($routes !== null) {
                $this->syncSupervisorRoutes($user, $routes);
            }

            $this->history->log($actor, [
                'actionType' => 'UPDATE',
                'targetType' => $user->role->value,
                'targetId' => $user->id,
                'message' => $user->role === Role::SubAdmin
                    ? 'Sub-admin profile updated by admin.'
                    : "{$user->role->value} {$user->name} updated by {$actor->role->value}",
                'before' => $before,
                'after' => $this->snapshot($user->fresh('supervisorRoutes')),
            ]);

            return $user->load(['supervisorRoutes', 'assignedSupervisor']);
        });
    }

    public function setDisabled(User $actor, User $user, bool $disabled): void
    {
        $label = $user->role->value;
        if ($user->disabled === $disabled) {
            throw new ApiException("{$label} is already ".($disabled ? 'disabled' : 'enabled').'.', 400);
        }
        $user->disabled = $disabled;
        $user->save();
        if ($disabled) {
            $user->tokens()->delete();
        }

        $this->history->log($actor, [
            'actionType' => $disabled ? 'DISABLE' : 'ENABLE',
            'targetType' => $label,
            'targetId' => $user->id,
            'message' => "{$label} {$user->name} ".($disabled ? 'disabled' : 'enabled')." by {$actor->role->value}",
            'details' => array_filter(['vendorId' => $user->vendor_id, 'supervisorId' => $user->supervisor_id, 'email' => $user->email]),
        ]);
    }

    public function softDelete(User $actor, User $user): void
    {
        if ($user->deleted) {
            throw new ApiException("{$user->role->value} is already deleted.", 400);
        }
        $vendors = $user->assignedVendors()->where('deleted', false)->count();
        if ($vendors > 0) {
            throw new ApiException("{$vendors} vendor(s) are under this supervisor. Move them to another supervisor before deleting.", 409);
        }
        if ($user->role === Role::SubAdmin) {
            $team = User::query()->onboardedBy($user->id)->where('deleted', false);
            $supervisors = (clone $team)->ofRole(Role::Supervisor)->count();
            $vendors = (clone $team)->ofRole(Role::Vendor)->count();
            if ($supervisors + $vendors > 0) {
                throw new ApiException("{$supervisors} supervisor(s) and {$vendors} vendor(s) are under this Sub Admin. Delete them first, or disable the Sub Admin instead.", 409);
            }
        }
        $user->deleted = true; // `disabled` is kept, so a restore brings back the same status
        $user->save();
        $user->tokens()->delete();

        $this->history->log($actor, [
            'actionType' => 'DELETE',
            'targetType' => $user->role->value,
            'targetId' => $user->id,
            'message' => "{$user->role->value} {$user->name} soft deleted by {$actor->role->value}",
            'details' => array_filter(['vendorId' => $user->vendor_id, 'supervisorId' => $user->supervisor_id, 'email' => $user->email]),
        ]);
    }

    /** Bring a soft-deleted account back, as long as the people above it still exist. */
    public function restore(User $actor, User $user): void
    {
        if (in_array($user->role, [Role::Supervisor, Role::Vendor], true) && ($user->onboardedBy === null || $user->onboardedBy->deleted)) {
            throw new ApiException('The Sub Admin of this account is deleted. Restore the Sub Admin first.', 409);
        }
        if ($user->role === Role::Vendor && $user->assignedSupervisor?->deleted) {
            throw new ApiException("The supervisor of this vendor ({$user->assignedSupervisor->name}) is deleted. Restore the supervisor first.", 409);
        }
        if ($user->role === Role::SubAdmin && ! $user->zones()->exists()) {
            throw new ApiException('The zone of this Sub Admin is deleted. Restore the zone first.', 409);
        }
        $user->deleted = false;
        $user->save();

        $this->history->log($actor, [
            'actionType' => 'RESTORE',
            'targetType' => $user->role->value,
            'targetId' => $user->id,
            'message' => "{$user->role->value} {$user->name} restored by {$actor->role->value}",
            'details' => array_filter(['vendorId' => $user->vendor_id, 'supervisorId' => $user->supervisor_id, 'email' => $user->email]),
        ]);
    }

    /**
     * Link vendors that have no supervisor yet, when exactly one supervisor
     * of the same Sub Admin has the vendor's route (used after imports of old
     * data, which had no vendor -> supervisor link).
     */
    public function linkUnassignedVendors(): int
    {
        $linked = 0;
        User::ofRole(Role::Vendor)->whereNull('supervisor_user_id')->whereNotNull('onboarded_by')->whereNotNull('route')
            ->eachById(function (User $vendor) use (&$linked) {
                $matches = User::ofRole(Role::Supervisor)->onboardedBy($vendor->onboarded_by)->where('deleted', false)
                    ->whereHas('supervisorRoutes', fn ($q) => $q->where('route', $vendor->route))->limit(2)->pluck('id');
                if ($matches->count() === 1) {
                    $vendor->supervisor_user_id = $matches->first();
                    $vendor->timestamps = false;
                    $vendor->save();
                    $linked++;
                }
            });

        return $linked;
    }

    /**
     * Sub Admin -> Supervisor -> Vendor: the supervisor must be an active one
     * of the vendor's Sub Admin and have the vendor's route.
     */
    private function assertSupervisorFits(int $supervisorId, ?int $subAdminId, mixed $route): void
    {
        $supervisor = User::ofRole(Role::Supervisor)->where('onboarded_by', $subAdminId)
            ->where('deleted', false)->where('disabled', false)->with('supervisorRoutes')->find($supervisorId);
        if ($supervisor === null) {
            throw new ApiException("No active supervisor with this ID in this Sub Admin's team.", 400);
        }
        $route = RouteValue::normalize($route);
        if (! in_array($route, $supervisor->supervisorRouteValues(), true)) {
            throw new ApiException("Route {$route} is not assigned to supervisor {$supervisor->name} ({$supervisor->supervisor_id}).", 400);
        }
    }

    /**
     * A supervisor keeps every route that their vendors are on.
     *
     * @param  list<mixed>  $routes
     */
    private function assertVendorRoutesKept(User $supervisor, array $routes): void
    {
        $lost = $supervisor->assignedVendors()->where('deleted', false)
            ->whereNotIn('route', array_map([RouteValue::class, 'normalize'], $routes))->distinct()->pluck('route')->all();
        if ($lost !== []) {
            throw new ApiException('Vendors of this supervisor are still on route(s) '.implode(', ', $lost).'. Move those vendors first.', 409);
        }
    }

    /** @param list<string> $routes */
    public function syncSupervisorRoutes(User $user, array $routes): void
    {
        $user->supervisorRoutes()->delete();
        foreach (array_values($routes) as $i => $route) {
            $user->supervisorRoutes()->create(['route' => RouteValue::normalize($route), 'position' => $i]);
        }
    }

    /** @param list<mixed> $routes */
    private function assertUnique(array $routes): void
    {
        $keys = array_map([RouteValue::class, 'normalize'], $routes);
        if (count(array_unique($keys)) !== count($keys)) {
            throw new ApiException('This route is already assigned to this supervisor.', 409);
        }
    }

    /**
     * @param  list<mixed>  $routes
     * @param  list<string|null>  $keep  routes the user already has: allowed even when disabled
     */
    private function assertRoutesExist(array $routes, ?string $message = null, array $keep = []): void
    {
        $wanted = array_unique(array_map([RouteValue::class, 'normalize'], $routes));
        $master = CollectionRoute::whereIn('route', $wanted)->get();
        $missing = array_values(array_diff($wanted, $master->pluck('route')->all()));
        $disabled = array_diff($master->where('disabled', true)->pluck('route')->all(), $keep);
        if ($disabled !== []) {
            throw new ApiException('Route '.implode(', ', $disabled).' is disabled. Choose another route, or ask an Admin to enable it.', 400);
        }
        if ($missing !== []) {
            throw new ApiException($message ?? 'Some route(s) do not exist in the master route list in schema: '.implode(', ', $missing), 400);
        }
    }

    /**
     * @param  list<int|string>  $zoneIds
     * @param  list<int>  $keep  zones the Sub Admin already has: allowed even when disabled
     */
    private function assertZonesUsable(array $zoneIds, array $keep = []): void
    {
        $disabled = Zone::whereIn('id', $zoneIds)->where('disabled', true)->whereNotIn('id', $keep)->pluck('name')->all();
        if ($disabled !== []) {
            throw new ApiException('Zone '.implode(', ', $disabled).' is disabled. Choose another zone, or enable it first.', 400);
        }
    }

    private function deletedHint(User $existing): string
    {
        return $existing->deleted ? " It belongs to the deleted {$existing->role->value} {$existing->name}; an Admin can restore that account." : '';
    }

    private function snapshot(User $user): array
    {
        return collect($user->only([
            'unique_id', 'name', 'nick_name', 'email', 'phone_no', 'vendor_id', 'supervisor_id', 'supervisor_user_id', 'route',
            'address_line', 'city', 'state', 'pincode', 'disabled', 'deleted',
        ]))->put('zones', $user->zones()->pluck('name')->all())
            ->put('supervisor_routes', $user->supervisorRoutes()->pluck('route')->all())->all();
    }
}
