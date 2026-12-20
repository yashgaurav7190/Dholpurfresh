<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\MilkReport;
use App\Models\User;

beforeEach(function () {
    CollectionRoute::create(['route' => '7']);
    CollectionRoute::create(['route' => 'LAKHANA']);
});

function vendorPayload(array $over = []): array
{
    return [
        'name' => 'Sangeeta', 'vendorId' => '290626', 'email' => 'v@example.com', 'phoneNumber' => '9876543210',
        'addressLine' => 'Praladpur', 'city' => 'Dholpur', 'state' => 'RJ', 'pincode' => '328001', 'route' => '7', ...$over,
    ];
}

it('onboards a vendor only on an existing route', function () {
    $me = actingAsRole(Role::SubAdmin);
    $supervisor = User::factory()->supervisor($me)->create();
    $supervisor->supervisorRoutes()->create(['route' => '7', 'position' => 0]);
    $under = ['assignedSupervisorId' => $supervisor->id];
    $this->postJson('/api/sub-admin/onboard-vendor', vendorPayload([...$under, 'route' => '99']))->assertStatus(400);
    $this->postJson('/api/sub-admin/onboard-vendor', vendorPayload([...$under, 'vendorId' => '12']))
        ->assertStatus(400)->assertJson(['message' => 'Invalid vendorId format. Must be 6 digits.']);
    $this->postJson('/api/sub-admin/onboard-vendor', vendorPayload($under))->assertCreated()->assertJsonPath('subAdmin.route', 7);
    $this->postJson('/api/sub-admin/onboard-vendor', vendorPayload([...$under, 'email' => 'other@example.com']))->assertStatus(409);
    $this->getJson('/api/sub-admin/get-all-vendors')->assertJsonCount(1, 'vendors');
});

it('onboards and edits a supervisor with routes', function () {
    actingAsRole(Role::SubAdmin);
    $payload = [...vendorPayload(), 'supervisorId' => '111111', 'routes' => ['7', 'LAKHANA']];
    unset($payload['vendorId'], $payload['route']);
    $this->postJson('/api/sub-admin/onboard-supervisor', [...$payload, 'routes' => ['7', 7]])->assertStatus(409);
    $id = $this->postJson('/api/sub-admin/onboard-supervisor', $payload)->assertCreated()
        ->assertJsonPath('subAdmin.supervisorRoutes', [7, 'LAKHANA'])->json('subAdmin._id');

    $this->putJson("/api/sub-admin/update-supervisor/{$id}", ['supervisorRoutes' => ['NOPE']])->assertStatus(400);
    $this->putJson("/api/sub-admin/update-supervisor/{$id}", ['supervisorRoutes' => ['LAKHANA']])->assertOk()
        ->assertJsonPath('supervisor.supervisorRoutes', ['LAKHANA']);

    $this->patchJson("/api/sub-admin/enable-disable-supervisor/{$id}", ['disabled' => true])->assertOk();
    $this->patchJson("/api/sub-admin/enable-disable-supervisor/{$id}", ['disabled' => true])->assertStatus(400);
    $this->patchJson("/api/sub-admin/soft-delete-supervisor/{$id}")->assertOk();
    $this->getJson('/api/sub-admin/get-all-supervisors')->assertJsonCount(0, 'supervisors');

    $this->getJson('/api/sub-admin/get-assigned-routes')->assertOk()->assertJsonPath('routes.0.route', 'LAKHANA');
});

it('disables vendors with no recent milk and reports dashboard totals', function () {
    $me = actingAsRole(Role::SubAdmin);
    $active = User::factory()->vendor($me, '7')->create();
    $idle = User::factory()->vendor($me, '7')->create();
    foreach (['Morning' => 10.5, 'Evening' => 4.5] as $shift => $w) {
        $r = new MilkReport(['uploaded_on' => now(), 'doc_date' => today(), 'shift' => $shift, 'vlc_uploader_code' => $active->vendor_id,
            'vlc_name' => 'x', 'milk_weight_ltr' => $w, 'fat_percentage' => 4, 'snf_percentage' => 8]);
        $r->uploaded_by = $me->id;
        $r->save();
    }

    $this->getJson('/api/sub-admin/get-dashboard-details')->assertOk()
        ->assertJson(['allVendorsCount' => 2, 'activeVendorsCount' => 1, 'inactiveVendorsCount' => 1,
            'milkWeightSumTodayMorning' => 10.5, 'milkWeightSumToday' => 15, 'totalmilkWeightSum' => 15]);
    expect($idle->fresh()->disabled)->toBeTrue()->and($active->fresh()->disabled)->toBeFalse();
});
