<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Give existing roles the permissions for the Queue page (Admin, Super Admin)
 * and the System Logs page (Super Admin). On a fresh database the seeder does it.
 */
return new class extends Migration
{
    private const GRANTS = ['queue.manage' => ['Admin', 'SuperAdmin'], 'logs.view' => ['SuperAdmin']];

    public function up(): void
    {
        if (Role::where('guard_name', 'web')->doesntExist()) {
            return;
        }
        foreach (self::GRANTS as $name => $roles) {
            $permission = Permission::findOrCreate($name, 'web');
            Role::whereIn('name', $roles)->where('guard_name', 'web')->get()->each->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::GRANTS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
