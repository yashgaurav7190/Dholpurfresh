<?php

use App\Enums\Role;
use App\Models\CollectionRoute;
use App\Models\User;
use App\Support\UniqueUserId;
use Database\Seeders\SubAdminUsersSeeder;
use Database\Seeders\SupervisorUsersSeeder;

beforeEach(function () {
    foreach (range(1, 31) as $n) {
        CollectionRoute::create(['route' => (string) $n]);
        CollectionRoute::create(['route' => "{$n}B"]);
    }
});

it('seeds the supervisors under their sub-admin with their routes, once', function () {
    $this->seed(SubAdminUsersSeeder::class);
    $this->seed(SupervisorUsersSeeder::class);
    $this->seed(SupervisorUsersSeeder::class);

    expect(User::ofRole(Role::Supervisor)->count())->toBe(75);

    $supervisor = User::where('supervisor_id', '001287')->firstOrFail();
    expect($supervisor->onboardedBy->name)->toBe('AMROHA MPD')
        ->and($supervisor->supervisorRoutes->pluck('route')->all())->toBe(['10', '25', '12B'])
        ->and(substr($supervisor->unique_id, 2, 6))->toBe(UniqueUserId::code($supervisor->onboardedBy->unique_id))
        ->and($supervisor->hasRole(Role::Supervisor->value))->toBeTrue();
});

it('skips supervisors whose sub-admin or route is missing', function () {
    $this->seed(SupervisorUsersSeeder::class);
    expect(User::ofRole(Role::Supervisor)->count())->toBe(0);

    $this->seed(SubAdminUsersSeeder::class);
    CollectionRoute::where('route', '25')->delete(); // used by 001287 and 001484 only
    $this->seed(SupervisorUsersSeeder::class);
    expect(User::ofRole(Role::Supervisor)->count())->toBe(73)
        ->and(User::where('supervisor_id', '001287')->exists())->toBeFalse();
});
