<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The organisation's Admin accounts.
 *
 *   php artisan db:seed --class=AdminUsersSeeder
 *
 * Safe to re-run: an email that already exists is skipped and left
 * unchanged (its role is never altered). The accounts have no password:
 * they sign in with an emailed OTP, or use "Forgot password" to set one.
 * Phone numbers are not known yet; fill them in on Super Admin → Admins.
 */
class AdminUsersSeeder extends Seeder
{
    /** @var list<array{name: string, email: string, phone?: string}> */
    private const ADMINS = [
        ['name' => 'Deep', 'email' => 'deepsingh484@gmail.com'],
        ['name' => 'MPD', 'email' => 'mpd.coordinator@bholebabadlp.com'],
        ['name' => 'Mandeep Gill', 'email' => 'mpd@bholebabadlp.com'],
        ['name' => 'Shashank Chaudhary', 'email' => 'shashankchaudhary737@gmail.com'],
    ];

    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        foreach (self::ADMINS as $admin) {
            $email = strtolower(trim($admin['email']));
            $existing = User::where('email', $email)->first();
            if ($existing !== null) {
                $this->command?->warn("Skipped {$email}: already exists as {$existing->role->value}.");

                continue;
            }

            $user = new User([
                'name' => $admin['name'],
                'email' => $email,
                'phone_no' => $admin['phone'] ?? '',
            ]);
            $user->role = Role::Admin;
            $user->save();

            $this->command?->info("Admin created: {$admin['name']} <{$email}>");
        }
    }
}
