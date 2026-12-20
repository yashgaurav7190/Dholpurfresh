<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\UniqueUserId;

beforeEach(function () {
    $this->sub = User::factory()->subAdmin()->create();
    $this->a = User::factory()->supervisor($this->sub)->create();
    $this->b = User::factory()->supervisor($this->sub)->create();
});

it('gives every role its own 32-character id', function () {
    $users = [
        'SA' => User::factory()->superAdmin()->create(), 'AD' => User::factory()->admin()->create(), 'SB' => $this->sub,
        'SP' => $this->a, 'VN' => User::factory()->vendor($this->sub)->create(),
    ];
    foreach ($users as $prefix => $user) {
        expect($user->fresh()->unique_id)->toMatch("/^{$prefix}[0-9A-Z]{30}$/");
    }
    expect(array_unique(array_map(fn ($u) => $u->unique_id, $users)))->toHaveCount(5)
        ->and(substr($users['AD']->unique_id, 2, 12))->toBe($users['AD']->created_at->format('ymdHis'));
});

it('puts the sub-admin and supervisor codes in the ids of their team', function () {
    $sub = UniqueUserId::code($this->sub->unique_id);
    $vendor = User::factory()->vendor($this->sub)->create(['supervisor_user_id' => $this->a->id]);
    expect(substr($this->a->unique_id, 2, 6))->toBe($sub)
        ->and(substr($vendor->unique_id, 2, 12))->toBe($sub.UniqueUserId::code($this->a->unique_id));

    // Ordinary edits keep the ID; moving the vendor changes only the supervisor part.
    $before = $vendor->unique_id;
    $vendor->update(['name' => 'New name']);
    expect($vendor->fresh()->unique_id)->toBe($before);
    $vendor->supervisor_user_id = $this->b->id;
    $vendor->save();
    expect($vendor->fresh()->unique_id)->toBe('VN'.$sub.UniqueUserId::code($this->b->unique_id).substr($before, 14));

    $unassigned = User::factory()->vendor($this->sub)->create();
    expect(substr($unassigned->unique_id, 2, 12))->toBe($sub.'000000');
});

it('returns the id in the api and never takes it from a request', function () {
    actAs($this->sub);
    $before = $this->a->unique_id;
    $this->putJson("/api/sub-admin/update-supervisor/{$this->a->id}", ['name' => 'X', 'uniqueId' => 'HACK', 'unique_id' => 'HACK'])
        ->assertOk()->assertJsonPath('supervisor.uniqueId', $before);
    expect((new User(['unique_id' => 'HACK']))->unique_id)->toBeNull();
    actingAsRole(Role::Admin);
    $this->getJson('/api/admin/get-all-sub-admins')->assertJsonPath('subadmins.0.uniqueId', $this->sub->unique_id);
});
