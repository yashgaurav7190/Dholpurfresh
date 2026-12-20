<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The organisation's vendors (data/vendors.csv, made from the sheets in
 * dholpur-vendor/), each under their Sub Admin and supervisor. Run
 * SubAdminUsersSeeder and SupervisorUsersSeeder first.
 *
 *   php artisan db:seed --class=VendorUsersSeeder
 *
 * The sheets do not name the supervisor, so it is found by Sub Admin + route:
 *  - several supervisors on the route: the one with the fewest routes;
 *  - none: the vendor has no supervisor until one is chosen in the edit form.
 *
 * Safe to re-run: an email or vendor ID that already exists is skipped and
 * left unchanged. Vendors disabled in the sheets are created disabled.
 */
class VendorUsersSeeder extends Seeder
{
    /** Used in the sheets but missing from the master list (migration add_master_routes). */
    private const EXTRA_ROUTES = ['3B', '32'];

    public function run(?string $file = null): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $created = $unassigned = $skipped = 0;

        foreach ($this->rows($file ?? __DIR__.'/data/vendors.csv')->groupBy('sub_admin_email') as $ownerEmail => $rows) {
            $owner = User::ofRole(Role::SubAdmin)->where('email', $ownerEmail)->first();
            if ($owner === null) {
                $this->command?->warn("Skipped {$rows->count()} vendors: Sub Admin {$ownerEmail} not found (run SubAdminUsersSeeder first).");
                $skipped += $rows->count();

                continue;
            }

            foreach (array_intersect(self::EXTRA_ROUTES, $rows->pluck('route')->all()) as $route) {
                CollectionRoute::withTrashed()->firstOrCreate(['route' => $route]);
            }
            $masterRoutes = CollectionRoute::pluck('route')->all();
            $supervisors = $this->supervisorsByRoute($owner);

            DB::transaction(function () use ($rows, $owner, $masterRoutes, $supervisors, &$created, &$unassigned, &$skipped) {
                foreach ($rows as $row) {
                    $problem = match (true) {
                        User::where('email', $row['email'])->exists() => 'email already exists',
                        User::where('vendor_id', $row['vendor_id'])->exists() => 'vendor ID already exists',
                        ! in_array($row['route'], $masterRoutes, true) => "route {$row['route']} is not in Manage Routes",
                        default => null,
                    };
                    if ($problem !== null) {
                        $this->command?->warn("Skipped {$row['vendor_id']} {$row['name']} <{$row['email']}>: {$problem}.");
                        $skipped++;

                        continue;
                    }

                    $vendor = new User([
                        'name' => $row['name'],
                        'email' => $row['email'],
                        'phone_no' => $row['phone'],
                        'vendor_id' => $row['vendor_id'],
                        'route' => $row['route'],
                        'address_line' => $row['address'],
                        'city' => $row['city'],
                        'state' => $row['state'],
                        'pincode' => $row['pincode'] !== '' ? $row['pincode'] : null,
                    ]);
                    $vendor->role = Role::Vendor;
                    $vendor->onboarded_by = $owner->id;
                    $vendor->supervisor_user_id = $supervisors[$row['route']] ?? null;
                    $vendor->disabled = $row['disabled'] === '1';
                    $vendor->save();

                    $created++;
                    $unassigned += $vendor->supervisor_user_id === null ? 1 : 0;
                }
            });

            $this->command?->info("{$owner->name}: {$rows->count()} vendors processed.");
        }

        $this->command?->info("Vendors created: {$created} ({$unassigned} without a supervisor), skipped: {$skipped}.");
    }

    /** @return Collection<int, array<string, string>> */
    private function rows(string $file): Collection
    {
        $handle = fopen($file, 'r');
        $header = fgetcsv($handle, escape: '');
        $rows = [];
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $rows[] = array_combine($header, $cells);
        }
        fclose($handle);

        return collect($rows);
    }

    /** @return array<string, int> route => supervisor user id */
    private function supervisorsByRoute(User $owner): array
    {
        $byRoute = [];
        $supervisors = User::ofRole(Role::Supervisor)->onboardedBy($owner->id)
            ->where('deleted', false)->where('disabled', false)->with('supervisorRoutes')->orderBy('id')->get()
            ->sortBy(fn (User $s) => $s->supervisorRoutes->count());
        foreach ($supervisors as $supervisor) {
            foreach ($supervisor->supervisorRouteValues() as $route) {
                $byRoute[$route] ??= $supervisor->id;
            }
        }

        return $byRoute;
    }
}
