<?php

use App\Enums\Role;
use App\Models\History;
use App\Models\User;

beforeEach(function () {
    $sub = User::factory()->subAdmin()->create();
    $vendor = fn (array $state) => User::factory()->role(Role::Vendor)->create(['onboarded_by' => $sub->id, ...$state]);
    $this->sub = $sub;
    $this->off = $vendor(['disabled' => true]);
    $this->deleted = $vendor(['disabled' => true, 'deleted' => true]);
    $this->supervisor = User::factory()->role(Role::Supervisor)->create(['onboarded_by' => $sub->id, 'disabled' => true]);
});

it('lets only the Super Admin enable all vendors', function () {
    foreach ([Role::Admin, Role::SubAdmin] as $role) {
        actingAsRole($role);
        $this->postJson('/api/super-admin/vendors/enable-all')->assertForbidden();
    }
    expect($this->off->fresh()->disabled)->toBeTrue();

    actingAsRole(Role::SuperAdmin);
    $this->postJson('/api/super-admin/vendors/enable-all')->assertOk()->assertJson(['enabledCount' => 1]);

    expect($this->off->fresh()->disabled)->toBeFalse()
        ->and($this->deleted->fresh()->disabled)->toBeTrue()
        ->and($this->supervisor->fresh()->disabled)->toBeTrue()
        ->and(History::where('action_type', 'ENABLE')->sole()->before)->toBe(['disabledVendorIds' => [$this->off->id]]);
    $this->postJson('/api/super-admin/vendors/enable-all')->assertOk()->assertJson(['enabledCount' => 0]);
    $this->getJson('/api/admin/history')->assertOk();
});

it('enables all vendors from the command line after confirmation', function () {
    $this->artisan('vendors:enable-all')->expectsConfirmation('Enable 1 disabled vendor(s)?', 'no')->assertFailed();
    expect($this->off->fresh()->disabled)->toBeTrue();

    $this->artisan('vendors:enable-all --force')->expectsOutput('Enabled 1 vendor(s).')->assertSuccessful();
    expect($this->off->fresh()->disabled)->toBeFalse();
});

it('gives enabled vendors the inactivity period before disabling them again', function () {
    $single = User::factory()->role(Role::Vendor)->create(['onboarded_by' => $this->sub->id, 'disabled' => true]);
    actingAsRole(Role::SuperAdmin);
    $this->patchJson("/api/records/vendors/{$single->id}/enable-disable", ['disabled' => false])->assertOk();
    $this->postJson('/api/super-admin/vendors/enable-all')->assertOk();

    $this->artisan('vendors:disable-inactive')->assertSuccessful();
    expect($this->off->fresh()->disabled)->toBeFalse()->and($single->fresh()->disabled)->toBeFalse();

    $this->travel(9)->days();
    $this->artisan('vendors:disable-inactive')->assertSuccessful();
    expect($this->off->fresh()->disabled)->toBeTrue()->and($single->fresh()->disabled)->toBeTrue();
});
