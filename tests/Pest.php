<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        // A migration fills the master routes; tests create the ones they need.
        CollectionRoute::query()->forceDelete();
    })
    ->in('Feature');

/** Create a user of the given role and authenticate as them. */
function actingAsRole(Role $role, array $attributes = []): User
{
    $factory = User::factory();
    $factory = match ($role) {
        Role::SubAdmin => $factory->subAdmin(),
        default => $factory->role($role),
    };
    $user = $factory->create($attributes);
    Sanctum::actingAs($user);

    return $user;
}

function actAs(User $user): User
{
    Sanctum::actingAs($user);

    return $user;
}
