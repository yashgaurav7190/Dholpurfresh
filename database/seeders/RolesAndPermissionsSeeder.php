<?php

namespace Database\Seeders;

use App\Enums\Role as RoleEnum;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the five roles and the permission catalogue.
 *
 * Safe to re-run: existing permissions are kept, missing ones are added, and
 * each role's grants are only seeded when the role is first created (so later
 * changes made on the permission screen are not overwritten). Pass
 * --reset via `php artisan permissions:reset` to restore the defaults.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(bool $reset = false): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(Permissions::ALL) as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (Permissions::defaults() as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $isNew = $role === null;
            $role ??= Role::create(['name' => $roleName, 'guard_name' => 'web']);

            if ($isNew || $reset || $roleName === RoleEnum::SuperAdmin->value) {
                $role->syncPermissions($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
