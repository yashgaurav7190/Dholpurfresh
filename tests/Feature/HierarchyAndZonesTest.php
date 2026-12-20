<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\SubAdminUsersSeeder;

beforeEach(function () {
    CollectionRoute::create(['route' => '7']);
    CollectionRoute::create(['route' => '8']);
    $this->sub = User::factory()->subAdmin()->create();
    $make = function (User $sub, array $routes) {
        $s = User::factory()->supervisor($sub)->create();
        foreach ($routes as $i => $route) {
            $s->supervisorRoutes()->create(['route' => $route, 'position' => $i]);
        }

        return $s;
    };
    $this->a = $make($this->sub, ['7', '8']);
    $this->b = $make($this->sub, ['7']);
    $this->foreign = $make(User::factory()->subAdmin()->create(), ['7']);
    $this->vendor = User::factory()->vendor($this->sub, '7')->create(['supervisor_user_id' => $this->a->id]);
});

it('manages zones and keeps a zone that is in use', function () {
    actingAsRole(Role::Admin);
    $id = $this->postJson('/api/admin/add-zone', ['name' => ' 1 '])->assertCreated()->assertJsonPath('zone.name', '1')->json('zone._id');
    $this->postJson('/api/admin/add-zone', ['name' => '1'])->assertStatus(409);
    $this->postJson('/api/admin/add-zone', ['name' => 'a, b'])->assertStatus(400);
    $this->putJson("/api/admin/edit-zone/{$id}", ['name' => 'One'])->assertOk()->assertJsonPath('zone.name', 'One');

    $this->sub->zones()->sync([$id]);
    $this->deleteJson("/api/admin/delete-zone/{$id}")->assertStatus(409);
    $this->sub->zones()->sync([Zone::create(['name' => 'Two'])->id]);
    $this->deleteJson("/api/admin/delete-zone/{$id}")->assertOk();

    actingAsRole(Role::SubAdmin);
    $this->getJson('/api/admin/get-all-zones')->assertForbidden();
    $this->postJson('/api/admin/add-zone', ['name' => 'X'])->assertForbidden();
});

it('requires at least one zone per sub-admin and lets zones be shared', function () {
    actingAsRole(Role::Admin);
    [$one, $two] = [Zone::create(['name' => '1']), Zone::create(['name' => '2'])];
    $payload = fn (string $email, $zones) => ['name' => 'S', 'nickName' => 'S', 'email' => $email, 'phoneNumber' => '9876543210',
        'addressLine' => 'x', 'city' => 'x', 'state' => 'x', 'pincode' => '328001', 'zoneIds' => $zones];

    $this->postJson('/api/admin/onboard-sub-admin', $payload('a@x.com', []))->assertStatus(400)->assertJsonPath('message', 'Please choose at least one zone.');
    $this->postJson('/api/admin/onboard-sub-admin', $payload('a@x.com', [999999]))->assertStatus(400);
    $id = $this->postJson('/api/admin/onboard-sub-admin', $payload('a@x.com', [$one->id, $two->id]))->assertCreated()->assertJsonPath('subAdmin.zone', '1, 2')->json('subAdmin._id');
    $this->postJson('/api/admin/onboard-sub-admin', $payload('b@x.com', [$one->id]))->assertCreated();

    $this->putJson("/api/admin/update-sub-admin/{$id}", ['zoneIds' => []])->assertStatus(400);
    $this->putJson("/api/admin/update-sub-admin/{$id}", ['zoneIds' => [$two->id]])->assertOk()->assertJsonPath('subAdmin.zones', [['_id' => $two->id, 'name' => '2']]);
});

it('puts a vendor only under a fitting supervisor of the same sub-admin', function () {
    actAs($this->sub);
    $payload = fn (array $over) => ['name' => 'V', 'vendorId' => '290626', 'email' => 'v@x.com', 'phoneNumber' => '9876543210',
        'addressLine' => 'x', 'city' => 'x', 'state' => 'x', 'pincode' => '328001', 'route' => '7', ...$over];

    $this->postJson('/api/sub-admin/onboard-vendor', $payload([]))->assertStatus(400)->assertJsonPath('message', 'Please choose the supervisor this vendor is under.');
    $this->postJson('/api/sub-admin/onboard-vendor', $payload(['assignedSupervisorId' => $this->foreign->id]))->assertStatus(400);
    $this->postJson('/api/sub-admin/onboard-vendor', $payload(['assignedSupervisorId' => $this->b->id, 'route' => '8']))->assertStatus(400);
    $this->postJson('/api/sub-admin/onboard-vendor', $payload(['assignedSupervisorId' => $this->b->id]))->assertCreated();

    $url = "/api/sub-admin/update-vendor/{$this->vendor->id}";
    $this->putJson($url, ['assignedSupervisorId' => $this->foreign->id])->assertStatus(400);
    $this->putJson($url, ['assignedSupervisorId' => $this->b->id, 'route' => '8'])->assertStatus(400);
    $this->putJson($url, ['assignedSupervisorId' => null, 'name' => 'New'])->assertOk()->assertJsonPath('vendor.assignedSupervisorId', $this->a->id);
    $this->putJson($url, ['assignedSupervisorId' => $this->b->id])->assertOk()->assertJsonPath('vendor.assignedSupervisor._id', $this->b->id);
});

it('shows a vendor to its own supervisor only, and unlinked vendors by route', function () {
    $count = function (User $supervisor) {
        actAs($supervisor);

        return $this->getJson('/api/supervisor/get-dashboard-details')->assertOk()->json('allVendorsCount');
    };
    expect([$count($this->a), $count($this->b), $count($this->foreign)])->toBe([1, 0, 0]);
    User::factory()->vendor($this->sub, '7')->create();
    expect([$count($this->a), $count($this->b), $count($this->foreign)])->toBe([2, 1, 0]);

    actingAsRole(Role::Admin);
    $supervisors = collect($this->getJson('/api/admin/get-all-supervisors')->json('vendors'))->pluck('vendorCount', '_id');
    expect([$supervisors[$this->a->id], $supervisors[$this->b->id], $supervisors[$this->foreign->id]])->toBe([2, 1, 0]);
    $vendors = collect($this->getJson('/api/admin/get-all-vendors')->json('vendors'))->keyBy('_id');
    expect(array_column($vendors[$this->vendor->id]['supervisors'], '_id'))->toBe([$this->a->id]);
});

it('does not delete a supervisor or drop a route while vendors depend on it', function () {
    actAs($this->sub);
    $this->patchJson("/api/sub-admin/soft-delete-supervisor/{$this->a->id}")->assertStatus(409);
    $this->putJson("/api/sub-admin/update-supervisor/{$this->a->id}", ['supervisorRoutes' => ['8']])->assertStatus(409);
    $this->putJson("/api/sub-admin/update-supervisor/{$this->a->id}", ['supervisorRoutes' => ['7']])->assertOk();
    $this->patchJson("/api/sub-admin/soft-delete-supervisor/{$this->b->id}")->assertOk();
});

it('seeds the real sub-admins with shared zones, once', function () {
    $before = User::ofRole(Role::SubAdmin)->count();
    $this->seed(SubAdminUsersSeeder::class);
    $this->seed(SubAdminUsersSeeder::class);
    expect(User::ofRole(Role::SubAdmin)->count() - $before)->toBe(15)
        ->and(User::ofRole(Role::SubAdmin)->whereDoesntHave('zones')->count())->toBe(0)
        ->and(Zone::whereIn('name', ['1', '2', '3'])->withCount('subAdmins')->orderBy('name')->pluck('sub_admins_count', 'name')->all())->toBe([1 => 4, 2 => 4, 3 => 7]);
});
