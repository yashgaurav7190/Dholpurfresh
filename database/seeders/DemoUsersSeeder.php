<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * One test account per role, for local development only.
 *
 *   php artisan db:seed --class=DemoUsersSeeder
 *
 * Sign in with the fixed OTP from OTP_FIXED_CODE (honoured only when
 * APP_ENV=local). Safe to re-run: existing accounts are left as they are.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoUsersSeeder only runs when APP_ENV=local.');
        }

        $this->call(RolesAndPermissionsSeeder::class);

        $route = CollectionRoute::withTrashed()->firstOrCreate(['route' => '1']);

        $make = function (Role $role, string $email, array $attributes = [], ?User $owner = null): User {
            $user = User::where('email', $email)->first();
            if ($user) {
                return $user;
            }
            $user = new User([
                'name' => "Demo {$role->value}",
                'email' => $email,
                'phone_no' => '9876543210',
                'address_line' => 'Demo address',
                'city' => 'Dholpur',
                'state' => 'Rajasthan',
                'pincode' => '328001',
                ...$attributes,
            ]);
            $user->role = $role;
            $user->onboarded_by = $owner?->id;
            $user->save();

            return $user;
        };

        $make(Role::SuperAdmin, 'superadmin@dholpurfresh.test');
        $make(Role::Admin, 'admin@dholpurfresh.test');
        $subAdmin = $make(Role::SubAdmin, 'subadmin@dholpurfresh.test', ['nick_name' => 'Demo']);
        if ($subAdmin->zones()->doesntExist()) {
            $subAdmin->zones()->attach(Zone::withTrashed()->firstOrCreate(['name' => 'Demo Zone'])->id);
        }
        $supervisor = $make(Role::Supervisor, 'supervisor@dholpurfresh.test', ['supervisor_id' => '100001'], $subAdmin);
        $supervisor->supervisorRoutes()->firstOrCreate(['route' => $route->route], ['position' => 0]);
        $vendor = $make(Role::Vendor, 'vendor@dholpurfresh.test', ['vendor_id' => '200001', 'route' => $route->route], $subAdmin);
        if ($vendor->supervisor_user_id === null) {
            $vendor->supervisor_user_id = $supervisor->id;
            $vendor->save();
        }
    }
}
