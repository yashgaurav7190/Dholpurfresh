<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\AdminUsersSeeder;

it('seeds the admin accounts once and never changes existing users', function () {
    User::factory()->role(Role::SuperAdmin)->create(['email' => 'mpd@bholebabadlp.com']);

    $this->seed(AdminUsersSeeder::class);
    $this->seed(AdminUsersSeeder::class);

    expect(User::ofRole(Role::Admin)->orderBy('email')->pluck('name', 'email')->all())->toBe([
        'deepsingh484@gmail.com' => 'Deep',
        'mpd.coordinator@bholebabadlp.com' => 'MPD',
        'shashankchaudhary737@gmail.com' => 'Shashank Chaudhary',
    ]);
    expect(User::where('email', 'mpd@bholebabadlp.com')->first()->role)->toBe(Role::SuperAdmin);
    expect(User::where('email', 'deepsingh484@gmail.com')->first()->hasPermissionTo('team.onboard-any'))->toBeTrue();
});
