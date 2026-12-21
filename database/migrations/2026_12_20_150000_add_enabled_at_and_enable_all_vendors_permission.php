<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * `users.enabled_at`: when a disabled account was last enabled, so the
 * automatic disabling gives that vendor time to send milk again. Also gives
 * an existing Super Admin role the "enable all vendors" permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('enabled_at')->nullable()->after('disabled');
        });

        $role = Role::where('name', 'SuperAdmin')->where('guard_name', 'web')->first();
        if ($role !== null) {
            $role->givePermissionTo(Permission::findOrCreate('vendors.enable-all', 'web'));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Permission::where('name', 'vendors.enable-all')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('enabled_at'));
    }
};
