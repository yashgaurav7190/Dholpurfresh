<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Enable/disable and soft delete for every record (users already have
 * `disabled` and `deleted`), and full rights for Admins on the Sub Admin
 * sections (see App\Support\Permissions).
 */
return new class extends Migration
{
    private const TABLES = [
        'routes', 'zones', 'milk_reports', 'sales_reports', 'assets_reports',
        'issued_assets', 'fixed_inventory_items', 'milk_van_timetable_rows',
    ];

    private const ADMIN_GRANTS = [
        'vendors.manage', 'supervisors.manage', 'routes.view', 'milk-reports.manage', 'sales-reports.manage',
        'assets-reports.manage', 'issued-assets.view-own', 'fixed-inventory.use', 'milk-van-timetable.manage',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('disabled')->default(false);
                $table->softDeletes()->index();
            });
        }

        // Fresh installs get these from RolesAndPermissionsSeeder.
        foreach (['Admin', 'SuperAdmin'] as $name) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();
            $role?->givePermissionTo(array_map(fn ($p) => Permission::findOrCreate($p, 'web'), self::ADMIN_GRANTS));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['disabled', 'deleted_at']));
        }
    }
};
