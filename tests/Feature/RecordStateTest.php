<?php

use App\Enums\Role;
use App\Models\AssetsReport;
use App\Models\CollectionRoute;
use App\Models\FixedInventory;
use App\Models\History;
use App\Models\IssuedAsset;
use App\Models\MaintenanceSetting;
use App\Models\MilkReport;
use App\Models\MilkVanTimetable;
use App\Models\UsedAsset;
use App\Models\User;
use App\Models\Zone;

beforeEach(function () {
    CollectionRoute::create(['route' => '7']);
    $this->sub = User::factory()->subAdmin()->create();
    $this->sup = User::factory()->supervisor($this->sub)->create();
    $this->sup->supervisorRoutes()->delete();
    $this->sup->supervisorRoutes()->create(['route' => '7', 'position' => 0]);
    $this->vendor = User::factory()->vendor($this->sub, '7')->create(['supervisor_user_id' => $this->sup->id]);
    $this->as = ['X-Sub-Admin-Id' => (string) $this->sub->id];
});

function milkRow(User $owner, string $code, float $weight = 10): MilkReport
{
    $r = new MilkReport(['uploaded_on' => now(), 'doc_date' => today(), 'shift' => 'Morning', 'vlc_uploader_code' => $code,
        'vlc_name' => 'x', 'milk_weight_ltr' => $weight, 'fat_percentage' => 4, 'snf_percentage' => 8]);
    $r->uploaded_by = $owner->id;
    $r->save();

    return $r;
}

it('lets admins edit, disable, delete and restore people, from the bottom up', function (Role $role) {
    actingAsRole($role);
    $this->putJson("/api/sub-admin/update-vendor/{$this->vendor->id}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('vendor.name', 'Renamed');
    $this->putJson("/api/sub-admin/update-supervisor/{$this->sup->id}", ['name' => 'Boss'])->assertOk();

    foreach (['vendors' => $this->vendor, 'supervisors' => $this->sup, 'sub-admins' => $this->sub] as $type => $user) {
        $this->patchJson("/api/records/{$type}/{$user->id}/enable-disable", ['disabled' => true])->assertOk();
        expect($user->fresh()->disabled)->toBeTrue();
        $this->patchJson("/api/records/{$type}/{$user->id}/enable-disable", ['disabled' => false])->assertOk();
    }

    $this->deleteJson("/api/records/sub-admins/{$this->sub->id}")->assertStatus(409);
    $this->deleteJson("/api/records/supervisors/{$this->sup->id}")->assertStatus(409);
    $this->deleteJson("/api/records/vendors/{$this->vendor->id}")->assertOk();
    $this->deleteJson("/api/records/supervisors/{$this->sup->id}")->assertOk();
    $this->deleteJson("/api/records/sub-admins/{$this->sub->id}")->assertOk();

    $this->getJson('/api/admin/get-all-vendors')->assertJsonCount(0, 'vendors');
    $this->getJson('/api/admin/get-all-vendors?deleted=1')->assertJsonCount(1, 'vendors')->assertJsonPath('vendors.0.deleted', true);
    $this->putJson("/api/sub-admin/update-vendor/{$this->vendor->id}", ['name' => 'Y'])->assertNotFound();

    $this->patchJson("/api/records/vendors/{$this->vendor->id}/restore")->assertStatus(409);
    $this->patchJson("/api/records/supervisors/{$this->sup->id}/restore")->assertStatus(409);
    foreach (['sub-admins' => $this->sub, 'supervisors' => $this->sup, 'vendors' => $this->vendor] as $type => $user) {
        $this->patchJson("/api/records/{$type}/{$user->id}/restore")->assertOk();
        expect($user->fresh()->isActive())->toBeTrue();
    }
    expect(History::where('action_type', 'RESTORE')->count())->toBe(3);
})->with([Role::SuperAdmin, Role::Admin]);

it('keeps admin accounts for the super admin only', function () {
    $other = User::factory()->admin()->create();
    $super = User::factory()->superAdmin()->create();
    actingAsRole(Role::Admin);
    $this->deleteJson("/api/records/admins/{$other->id}")->assertForbidden();

    $me = actingAsRole(Role::SuperAdmin);
    $this->deleteJson("/api/records/admins/{$other->id}")->assertOk();
    $this->patchJson("/api/records/admins/{$other->id}/restore")->assertOk();
    $this->deleteJson("/api/records/admins/{$me->id}")->assertNotFound();
    $this->patchJson("/api/records/admins/{$super->id}/enable-disable", ['disabled' => true])->assertNotFound();
});

it('limits sub-admins to their own records and lets only admins restore', function () {
    $foreign = milkRow(User::factory()->subAdmin()->create(), '999999');
    $own = milkRow($this->sub, $this->vendor->vendor_id);
    $zone = Zone::create(['name' => 'Z']);
    actAs($this->sub);

    $this->deleteJson("/api/records/milk-reports/{$foreign->id}")->assertNotFound();
    $this->patchJson("/api/records/milk-reports/{$foreign->id}/enable-disable", ['disabled' => true])->assertNotFound();
    $this->deleteJson("/api/records/milk-reports/{$own->id}")->assertOk();
    $this->patchJson("/api/records/milk-reports/{$own->id}/restore")->assertForbidden();
    $this->deleteJson("/api/records/zones/{$zone->id}")->assertForbidden();
    // The header and ?deleted=1 are for Admins only.
    $this->getJson('/api/sub-admin/get-uploaded-milk-report?deleted=1', ['X-Sub-Admin-Id' => (string) $foreign->uploaded_by])
        ->assertJsonPath('pagination.totalReports', 0);

    actingAsRole(Role::Admin);
    $this->getJson('/api/sub-admin/get-uploaded-milk-report?deleted=1')->assertJsonPath('data.0._id', $own->id);
    $again = milkRow($this->sub, $this->vendor->vendor_id);
    $this->patchJson("/api/records/milk-reports/{$own->id}/restore")->assertStatus(409);
    $again->forceDelete();
    $this->patchJson("/api/records/milk-reports/{$own->id}/restore")->assertOk();
});

it('hides disabled milk from supervisors and vendors and leaves it out of totals', function () {
    $row = milkRow($this->sub, $this->vendor->vendor_id, 12);
    milkRow($this->sub, $this->vendor->vendor_id, 5);
    actingAsRole(Role::Admin);
    $this->patchJson("/api/records/milk-reports/{$row->id}/enable-disable", ['disabled' => true])->assertOk();
    $this->getJson('/api/sub-admin/get-uploaded-milk-report', $this->as)
        ->assertJsonPath('pagination.totalReports', 2)->assertJsonPath('summary.totalMilkWeightLtr', 5);

    actAs($this->sup);
    $this->getJson('/api/supervisor/get-dashboard-details')->assertJsonPath('milkWeightSum', 5);
    $this->getJson('/api/supervisor/get-uploaded-milk-report')->assertJsonPath('totalReports', 1);
    $this->getJson('/api/supervisor/get-all-vendors')->assertJsonPath('vendors.0.totalMilkQuantity', 5);
    actAs($this->vendor);
    $this->getJson('/api/vendor/get-milk-report')->assertJsonPath('pagination.total', 1);
    actAs($this->sub);
    $this->getJson('/api/sub-admin/get-dashboard-details')->assertJsonPath('milkWeightSum', 5)->assertJsonPath('totalmilkWeightSum', 5);
});

it('lets admins work in a chosen sub-admin, and asks for one when needed', function () {
    $admin = actingAsRole(Role::Admin);
    $body = ['docDate' => today()->toDateString(), 'shift' => 'Evening', 'vlcUploaderCode' => '1', 'vlcName' => 'V', 'milkWeightLtr' => 1, 'fatPercentage' => 4, 'snfPercentage' => 8];
    $this->postJson('/api/sub-admin/manual-milk-report-entry', $body)->assertStatus(400);
    $this->postJson('/api/sub-admin/manual-milk-report-entry', $body, ['X-Sub-Admin-Id' => (string) $admin->id])->assertNotFound();
    $id = $this->postJson('/api/sub-admin/manual-milk-report-entry', $body, $this->as)->assertCreated()->json('data._id');
    expect(MilkReport::find($id)->uploaded_by)->toBe($this->sub->id);
    $this->putJson("/api/sub-admin/update-milk-report/{$id}", ['vlcName' => 'W'])->assertOk()->assertJsonPath('data.vlcName', 'W');
    $this->getJson('/api/sub-admin/get-uploaded-milk-report')->assertOk()->assertJsonPath('data.0.subAdmin', $this->sub->name);
});

it('refuses to delete routes and zones in use, and to use disabled ones', function () {
    actingAsRole(Role::Admin);
    $route = CollectionRoute::where('route', '7')->first();
    $spare = CollectionRoute::create(['route' => '8']);
    $this->deleteJson("/api/records/routes/{$route->id}")->assertStatus(409);
    $this->deleteJson("/api/admin/delete-route/{$spare->id}")->assertOk();
    $this->postJson('/api/admin/add-route', ['route' => '8'])->assertStatus(409);
    $this->getJson('/api/admin/get-all-routes?deleted=1')->assertJsonCount(1, 'routes');
    $this->patchJson("/api/records/routes/{$spare->id}/restore")->assertOk();

    $this->patchJson("/api/records/routes/{$route->id}/enable-disable", ['disabled' => true])->assertOk();
    $this->patchJson("/api/records/routes/{$spare->id}/enable-disable", ['disabled' => true])->assertOk();
    // The route people already have stays; a disabled one can't be newly chosen.
    $this->putJson("/api/sub-admin/update-supervisor/{$this->sup->id}", ['supervisorRoutes' => ['7']])->assertOk();
    $this->putJson("/api/sub-admin/update-supervisor/{$this->sup->id}", ['supervisorRoutes' => ['7', '8']])->assertStatus(400);

    $used = $this->sub->zones()->first() ?? tap(Zone::create(['name' => 'U']), fn ($z) => $this->sub->zones()->attach($z->id));
    $off = Zone::create(['name' => 'Off']);
    $this->deleteJson("/api/records/zones/{$used->id}")->assertStatus(409);
    $this->patchJson("/api/records/zones/{$off->id}/enable-disable", ['disabled' => true])->assertOk();
    $this->putJson("/api/admin/update-sub-admin/{$this->sub->id}", ['zoneIds' => [$off->id]])->assertStatus(400);
});

it('returns assets to stock on delete and takes them again on restore', function () {
    actingAsRole(Role::Admin);
    $issued = $this->postJson('/api/admin/add-issued-assets', ['subAdminId' => $this->sub->id, 'battery' => 10])->assertCreated()->json('data._id');
    $id = $this->postJson('/api/sub-admin/add-assets-report', ['vlcCode' => '100', 'rtNo' => '1', 'vlcName' => 'A', 'battery' => 4], $this->as)->assertOk()->json('data._id');
    $used = fn () => UsedAsset::where('sub_admin_id', $this->sub->id)->value('battery');
    expect($used())->toBe(4);
    $this->deleteJson("/api/records/issued-assets/{$issued}")->assertStatus(409);

    $this->deleteJson("/api/records/assets-reports/{$id}")->assertOk();
    expect($used())->toBe(0)->and(AssetsReport::count())->toBe(0);
    $this->patchJson("/api/records/assets-reports/{$id}/restore")->assertOk();
    expect($used())->toBe(4);

    // Adding the same VLC + RT No after a delete reuses the record.
    $this->deleteJson("/api/records/assets-reports/{$id}")->assertOk();
    $this->postJson('/api/sub-admin/add-assets-report', ['vlcCode' => '100', 'rtNo' => '1', 'vlcName' => 'A', 'battery' => 6], $this->as)->assertOk()->assertJsonPath('data._id', $id);
    expect($used())->toBe(6);
    $this->deleteJson("/api/records/assets-reports/{$id}")->assertOk();

    $this->patchJson("/api/records/issued-assets/{$issued}/enable-disable", ['disabled' => true])->assertOk();
    $this->patchJson("/api/records/assets-reports/{$id}/restore")->assertStatus(400);
    $this->deleteJson("/api/records/issued-assets/{$issued}")->assertOk();
    $this->postJson('/api/admin/add-issued-assets', ['subAdminId' => $this->sub->id, 'battery' => 3])->assertCreated()->assertJsonPath('data._id', $issued);
    expect(IssuedAsset::first()->disabled)->toBeFalse();
});

it('manages timetable rows and fixed inventory items', function () {
    $table = MilkVanTimetable::create(['sub_admin_id' => $this->sub->id, 'original_file_name' => 'f', 'sheet_name' => 's', 'columns' => ['RT NO'], 'uploaded_at' => now()]);
    $row = $table->rows()->create(['route_number' => '1', 'position' => 1, 'data' => ['RT NO' => '1']]);
    $inventory = FixedInventory::create(['sub_admin_id' => $this->sub->id, 'catalog' => ['Chair', 'Desk']]);
    $chair = $inventory->items()->create(['item_name' => 'Chair', 'issued_quantity' => 5, 'used_quantity' => 0]);
    $desk = $inventory->items()->create(['item_name' => 'Desk', 'issued_quantity' => 5, 'used_quantity' => 1]);

    actingAsRole(Role::Admin);
    $this->patchJson("/api/records/timetable-rows/{$row->id}/enable-disable", ['disabled' => true])->assertOk();
    $this->getJson('/api/sub-admin/milk-van-timetable', $this->as)->assertJsonPath('timetable.rows.0.disabled', true);
    $this->deleteJson("/api/records/timetable-rows/{$row->id}")->assertOk();
    $this->getJson('/api/sub-admin/milk-van-timetable?deleted=1', $this->as)->assertJsonCount(1, 'timetable.rows');
    $this->patchJson("/api/records/timetable-rows/{$row->id}/restore")->assertOk();

    $this->deleteJson("/api/records/fixed-inventory-items/{$desk->id}")->assertStatus(409);
    $this->deleteJson("/api/records/fixed-inventory-items/{$chair->id}")->assertOk();
    $this->getJson("/api/admin/fixed-inventory?subAdminId={$this->sub->id}")->assertJsonCount(1, 'data.items')->assertJsonPath('data.catalog', ['Desk']);
    $this->patchJson("/api/records/fixed-inventory-items/{$chair->id}/restore")->assertOk();
    $this->patchJson("/api/records/fixed-inventory-items/{$chair->id}/enable-disable", ['disabled' => true])->assertOk();
    $this->postJson('/api/sub-admin/fixed-inventory/use', ['itemName' => 'Chair', 'quantity' => 1], $this->as)->assertStatus(400);
});

it('keeps admins working during maintenance', function () {
    MaintenanceSetting::query()->update(['is_maintenance_mode' => true]);
    if (! MaintenanceSetting::enabled()) {
        (new MaintenanceSetting)->forceFill(['is_maintenance_mode' => true])->save();
    }
    actAs($this->sub);
    $this->getJson('/api/sub-admin/get-all-vendors')->assertStatus(423);
    actingAsRole(Role::Admin);
    $this->getJson('/api/sub-admin/get-all-vendors')->assertOk();
});
