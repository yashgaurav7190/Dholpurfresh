<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * - Zones become a master list managed by Admins. A Sub Admin has one or more
 *   zones and a zone may be shared, replacing the unique `users.zone` text.
 * - Vendors sit under one supervisor (Sub Admin -> Supervisor -> Vendor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('sub_admin_zone', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('zone_id')->constrained()->restrictOnDelete();
            $table->primary(['user_id', 'zone_id']);
        });

        foreach (DB::table('users')->whereNotNull('zone')->where('zone', '!=', '')->get(['id', 'zone']) as $user) {
            $name = mb_substr(trim($user->zone), 0, 100);
            $zoneId = DB::table('zones')->where('name', $name)->value('id')
                ?? DB::table('zones')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('sub_admin_zone')->insert(['user_id' => $user->id, 'zone_id' => $zoneId]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['zone']);
            $table->dropColumn('zone');
            $table->foreignId('supervisor_user_id')->nullable()->after('onboarded_by')
                ->comment('Vendor: the supervisor (users.id) it sits under')
                ->constrained('users')->nullOnDelete();
        });

        // Link existing vendors where exactly one supervisor of the same Sub
        // Admin has the vendor's route. Ambiguous vendors stay unlinked.
        DB::statement(<<<'SQL'
            UPDATE users v
            JOIN (
                SELECT ven.id AS vendor, MIN(sup.id) AS supervisor
                FROM users ven
                JOIN users sup ON sup.role = 'Supervisor' AND sup.deleted = 0 AND sup.onboarded_by = ven.onboarded_by
                JOIN supervisor_routes r ON r.user_id = sup.id AND r.route = ven.route
                WHERE ven.role = 'Vendor'
                GROUP BY ven.id
                HAVING COUNT(DISTINCT sup.id) = 1
            ) m ON m.vendor = v.id
            SET v.supervisor_user_id = m.supervisor
            SQL);

        // The seeder only grants defaults to new roles; cover existing ones.
        $roles = Role::whereIn('name', ['Admin', 'SuperAdmin'])->where('guard_name', 'web')->get();
        if ($roles->isNotEmpty()) {
            $permission = Permission::findOrCreate('zones.manage', 'web');
            $roles->each(fn (Role $role) => $role->givePermissionTo($permission));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supervisor_user_id');
            // Not unique: zones may be shared now.
            $table->string('zone')->nullable()->after('supervisor_id');
        });
        $names = DB::table('sub_admin_zone')->join('zones', 'zones.id', '=', 'zone_id')->orderBy('zones.name')->get(['user_id', 'name']);
        foreach ($names->groupBy('user_id') as $userId => $rows) {
            DB::table('users')->where('id', $userId)->update(['zone' => mb_substr($rows->pluck('name')->implode(', '), 0, 255)]);
        }
        // up() drops users_zone_unique, so recreate that index name (non-unique).
        Schema::table('users', fn (Blueprint $table) => $table->index('zone', 'users_zone_unique'));
        Schema::dropIfExists('sub_admin_zone');
        Schema::dropIfExists('zones');
        Permission::where('name', 'zones.manage')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
