<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Permissions;

dataset('forbidden', [
    'sub-admin -> admin area' => [Role::SubAdmin, 'GET', '/api/admin/get-dashboard-details'],
    'sub-admin -> admin history' => [Role::SubAdmin, 'GET', '/api/admin/history'],
    'supervisor -> admin area' => [Role::Supervisor, 'POST', '/api/admin/add-route'],
    'vendor -> sub-admin area' => [Role::Vendor, 'GET', '/api/sub-admin/get-all-vendors'],
    'vendor -> supervisor area' => [Role::Vendor, 'GET', '/api/supervisor/get-all-vendors'],
    'supervisor -> vendor area' => [Role::Supervisor, 'GET', '/api/vendor/get-milk-report'],
    'admin -> sub-admin dashboard' => [Role::Admin, 'GET', '/api/sub-admin/get-dashboard-details'],
    'admin -> super-admin area' => [Role::Admin, 'GET', '/api/super-admin/admins'],
    'admin -> permissions' => [Role::Admin, 'PUT', '/api/super-admin/roles/Admin'],
    'supervisor -> verify password' => [Role::Supervisor, 'POST', '/api/auth/verify-password'],
]);

it('forbids roles from other areas', function (Role $role, string $method, string $uri) {
    $attrs = $role === Role::Supervisor || $role === Role::Vendor
        ? ['onboarded_by' => User::factory()->subAdmin()->create()->id]
        : [];
    actingAsRole($role, $attrs);
    $this->json($method, $uri)->assertStatus(403);
})->with('forbidden');

it('gives super admins every admin permission', function () {
    actingAsRole(Role::SuperAdmin);
    $this->getJson('/api/admin/get-dashboard-details')->assertOk();
    $this->getJson('/api/super-admin/admins')->assertOk();
});

it('does not let a sub-admin touch another sub-admin\'s vendors or supervisors', function () {
    $other = User::factory()->subAdmin()->create();
    $vendor = User::factory()->vendor($other)->create();
    $supervisor = User::factory()->supervisor($other)->create();

    actingAsRole(Role::SubAdmin);
    $this->putJson("/api/sub-admin/update-vendor/{$vendor->id}", ['name' => 'X'])->assertNotFound();
    $this->patchJson("/api/sub-admin/enable-disable-vendor/{$vendor->id}", ['disabled' => true])->assertNotFound();
    $this->patchJson("/api/sub-admin/soft-delete-supervisor/{$supervisor->id}")->assertNotFound();
    expect($vendor->fresh()->disabled)->toBeFalse();
});

it('ignores attempts to change role or owner through update payloads', function () {
    $me = actingAsRole(Role::SubAdmin);
    $vendor = User::factory()->vendor($me)->create();
    $this->putJson("/api/sub-admin/update-vendor/{$vendor->id}", ['name' => 'New', 'role' => 'Admin', 'onboarded_by' => 999])->assertOk();
    $vendor->refresh();
    expect($vendor->role)->toBe(Role::Vendor)
        ->and($vendor->onboarded_by)->toBe($me->id)
        ->and($vendor->hasRole('Admin'))->toBeFalse();
});

it('applies permission changes made by the super admin', function () {
    $admin = User::factory()->admin()->create();
    actAs($admin);
    $this->getJson('/api/admin/get-all-routes')->assertOk();

    actingAsRole(Role::SuperAdmin);
    $perms = collect(Permissions::defaults()['Admin'])->reject(fn ($p) => $p === 'routes.manage')->values()->all();
    $this->putJson('/api/super-admin/roles/Admin', ['permissions' => $perms])->assertOk();

    actAs($admin->fresh());
    $this->getJson('/api/admin/get-all-routes')->assertStatus(403);
});

it('never lets the super admin lose admin and permission management', function () {
    actingAsRole(Role::SuperAdmin);
    $this->putJson('/api/super-admin/roles/SuperAdmin', ['permissions' => []])->assertOk();
    $this->getJson('/api/super-admin/roles')->assertOk();
});
