<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Admins (and Super Admins) can now onboard vendors and supervisors for any
 * Sub Admin. The seeder only grants defaults to new roles, so give the new
 * permission to the existing Admin and Super Admin roles here. On a fresh
 * database (no roles yet) the seeder does it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roles = Role::whereIn('name', ['Admin', 'SuperAdmin'])->where('guard_name', 'web')->get();
        if ($roles->isEmpty()) {
            return;
        }
        $permission = Permission::findOrCreate('team.onboard-any', 'web');
        foreach ($roles as $role) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'team.onboard-any')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
