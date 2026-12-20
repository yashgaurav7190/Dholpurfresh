<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Support\UniqueUserId;
use Database\Seeders\VendorUsersSeeder;

/** Seed from a small file: the real one (1,923 rows) is checked below without the database. */
function seedVendors(array $rows): void
{
    $file = tempnam(sys_get_temp_dir(), 'vendors');
    $lines = ['sub_admin_email,vendor_id,name,email,phone,address,city,state,pincode,route,disabled'];
    foreach ($rows as [$owner, $id, $route, $pincode, $disabled]) {
        $lines[] = "{$owner},{$id},Vendor {$id},v{$id}@example.com,+919876543210,Main Road,Dholpur,UP,{$pincode},{$route},{$disabled}";
    }
    file_put_contents($file, implode("\n", $lines)."\n");
    app(VendorUsersSeeder::class)->setContainer(app())->run($file);
    unlink($file);
}

it('seeds vendors under their sub-admin and the supervisor with the fewest routes', function () {
    foreach (['1', '2', '3', '4', '5'] as $route) {
        CollectionRoute::create(['route' => $route]);
    }
    $sub = User::factory()->subAdmin()->create(['email' => 'sub@example.com']);
    $wide = User::factory()->supervisor($sub)->create();
    $narrow = User::factory()->supervisor($sub)->create();
    foreach ([[$wide, ['1', '2', '3']], [$narrow, ['2']]] as [$user, $routes]) {
        $user->supervisorRoutes()->delete();
        foreach ($routes as $i => $route) {
            $user->supervisorRoutes()->create(['route' => $route, 'position' => $i]);
        }
    }

    $rows = [
        ['sub@example.com', '100001', '1', '283111', 0],
        ['sub@example.com', '100002', '2', '', 1],
        ['sub@example.com', '100003', '4', '283111', 0],   // nobody has route 4
        ['sub@example.com', '100004', '3B', '283111', 0],  // route added by the seeder
        ['sub@example.com', '100005', '99', '283111', 0],  // unknown route: skipped
        ['nobody@example.com', '100006', '1', '283111', 0], // unknown Sub Admin: skipped
    ];
    seedVendors($rows);
    seedVendors($rows);

    $vendors = User::ofRole(Role::Vendor)->orderBy('vendor_id')->get()->keyBy('vendor_id');
    expect($vendors->map(fn ($v) => $v->supervisor_user_id)->all())
        ->toBe(['100001' => $wide->id, '100002' => $narrow->id, '100003' => null, '100004' => null])
        ->and($vendors['100002']->disabled)->toBeTrue()
        ->and($vendors['100002']->pincode)->toBeNull()
        ->and($vendors['100001']->disabled)->toBeFalse()
        ->and($vendors['100001']->onboarded_by)->toBe($sub->id)
        ->and(substr($vendors['100001']->unique_id, 2, 12))
        ->toBe(UniqueUserId::code($sub->unique_id).UniqueUserId::code($wide->unique_id))
        ->and(CollectionRoute::where('route', '3B')->exists())->toBeTrue();
});

it('has a valid vendor data file', function () {
    $handle = fopen(database_path('seeders/data/vendors.csv'), 'r');
    $header = fgetcsv($handle, escape: '');
    $ids = $emails = $bad = [];
    while (($cells = fgetcsv($handle, escape: '')) !== false) {
        $row = array_combine($header, $cells);
        $ids[] = $row['vendor_id'];
        $emails[] = $row['email'];
        if (! preg_match('/^\d{6}$/', $row['vendor_id']) || ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)
            || $row['email'] !== strtolower($row['email']) || ! preg_match('/^\+91\d{10}$/', $row['phone'])
            || ! preg_match('/^(\d{6})?$/', $row['pincode']) || ! preg_match('/^\d{1,2}B?$/', $row['route'])
            || in_array('', [$row['name'], $row['address'], $row['city'], $row['state']], true)) {
            $bad[] = $row['vendor_id'];
        }
    }
    expect($bad)->toBe([])->and(count(array_unique($ids)))->toBe(1923)->and(count(array_unique($emails)))->toBe(1923);
});
