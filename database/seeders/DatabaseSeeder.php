<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\MaintenanceSetting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Required initial configuration: roles, permissions, the maintenance
     * flag, and (when SUPER_ADMIN_EMAIL is set in .env) the first Super Admin.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        if (MaintenanceSetting::query()->doesntExist()) {
            MaintenanceSetting::create(['is_maintenance_mode' => false]);
        }

        $email = strtolower(trim((string) config('dholpur.super_admin.email')));
        if ($email !== '' && User::where('email', $email)->doesntExist()) {
            $user = new User([
                'name' => (string) config('dholpur.super_admin.name'),
                'email' => $email,
                'phone_no' => (string) config('dholpur.super_admin.phone'),
            ]);
            $user->role = Role::SuperAdmin;
            $user->save();
            $this->command?->info("Super Admin created: {$email} (signs in with an emailed OTP).");
        }
    }
}
