<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\History;
use App\Models\User;
use App\Models\Zone;

it('manages routes and treats "20" and 20 as the same route', function () {
    actingAsRole(Role::Admin);
    $id = $this->postJson('/api/admin/add-route', ['route' => 20])->assertCreated()->assertJsonPath('route.route', 20)->json('route._id');
    $this->postJson('/api/admin/add-route', ['route' => '20'])->assertStatus(409);
    $this->postJson('/api/admin/add-route', ['route' => 'LAKHANA'])->assertCreated();
    $this->postJson('/api/admin/add-route', ['route' => 3])->assertCreated();

    // Text first, then numbers ascending.
    expect(collect($this->getJson('/api/admin/get-all-routes')->json('routes'))->pluck('route')->all())->toBe(['LAKHANA', 3, 20]);

    $this->putJson("/api/admin/edit-route/{$id}", ['route' => '3'])->assertStatus(409);
    $this->putJson("/api/admin/edit-route/{$id}", ['route' => '21'])->assertOk()->assertJsonPath('route.route', 21);
    $this->deleteJson("/api/admin/delete-route/{$id}")->assertOk();
    expect(CollectionRoute::count())->toBe(2);
    expect(History::where('target_type', 'Route')->where('action_type', '!=', 'ACCESS')->count())->toBe(5);
});

it('onboards and updates sub-admins with the original validation rules', function () {
    actingAsRole(Role::Admin);
    $zone = Zone::create(['name' => 'North']);
    $payload = [
        'name' => 'Ravi', 'nickName' => 'R', 'email' => 'RAVI@Example.com', 'phoneNumber' => '9876543210',
        'addressLine' => 'Main road', 'city' => 'Dholpur', 'state' => 'RJ', 'pincode' => '328001', 'zoneIds' => [$zone->id],
    ];
    $this->postJson('/api/admin/onboard-sub-admin', [...$payload, 'pincode' => '12'])
        ->assertStatus(400)->assertJson(['message' => 'Invalid pincode format. Must be 6 digits.']);
    $id = $this->postJson('/api/admin/onboard-sub-admin', $payload)->assertCreated()
        ->assertJsonPath('subAdmin.email', 'ravi@example.com')->assertJsonPath('subAdmin.address.city', 'Dholpur')->json('subAdmin._id');
    $this->postJson('/api/admin/onboard-sub-admin', $payload)->assertStatus(409);

    $this->putJson("/api/admin/update-sub-admin/{$id}", ['address' => ['city' => 'Bari']])->assertOk()->assertJsonPath('subAdmin.address.city', 'Bari');
    expect(User::find($id)->hasRole('SubAdmin'))->toBeTrue();
    $this->getJson('/api/admin/get-all-sub-admins')->assertOk()->assertJsonCount(1, 'subadmins');
});

it('counts users per role on the dashboard', function () {
    actingAsRole(Role::Admin);
    $sub = User::factory()->subAdmin()->create();
    User::factory()->vendor($sub)->count(2)->create();
    User::factory()->vendor($sub)->create(['disabled' => true]);
    $this->getJson('/api/admin/get-dashboard-details')->assertOk()
        ->assertJsonPath('users.vendor', ['total' => 3, 'active' => 2, 'inactive' => 1])
        ->assertJsonPath('users.subAdmin.total', 1);
});

it('toggles maintenance mode', function () {
    actingAsRole(Role::Admin);
    $this->postJson('/api/admin/enable-maintenance-mode')->assertOk();
    $this->getJson('/api/admin/get-maintenance-status')->assertJson(['isMaintenanceMode' => true]);
    $this->postJson('/api/admin/disable-maintenance-mode')->assertOk();
    $this->getJson('/api/admin/get-maintenance-status')->assertJson(['isMaintenanceMode' => false]);
});

it('lets a super admin create and disable admins', function () {
    actingAsRole(Role::SuperAdmin);
    $id = $this->postJson('/api/super-admin/admins', ['name' => 'Ops', 'email' => 'ops@example.com', 'phoneNumber' => '9876543210'])
        ->assertCreated()->assertJsonPath('admin.role', 'Admin')->json('admin._id');
    $admin = User::find($id);
    $token = $admin->createToken('t')->plainTextToken;
    $this->patchJson("/api/super-admin/admins/{$id}/enable-disable", ['disabled' => true])->assertOk();
    expect($admin->fresh()->disabled)->toBeTrue()->and($admin->tokens()->count())->toBe(0);
});

it('shows the full history to admins and only own history to sub-admins', function () {
    $a = User::factory()->subAdmin()->create();
    $b = User::factory()->subAdmin()->create();
    History::create(['actor_id' => $a->id, 'actor_role' => 'SubAdmin', 'action_type' => 'CREATE', 'message' => 'A did it', 'sub_admin_id' => $a->id]);
    History::create(['actor_id' => $b->id, 'actor_role' => 'SubAdmin', 'action_type' => 'CREATE', 'message' => 'B did it', 'sub_admin_id' => $b->id]);

    actAs($a);
    $events = collect($this->getJson('/api/sub-admin/history')->assertOk()->json('events'))->pluck('message');
    expect($events)->toContain('A did it')->not->toContain('B did it');

    actingAsRole(Role::Admin);
    $this->getJson('/api/admin/history?search=did')->assertOk()->assertJsonPath('total', 2);
});
