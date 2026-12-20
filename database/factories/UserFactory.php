<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone_no' => (string) fake()->numerify('9#########'),
            'address_line' => fake()->streetAddress(),
            'city' => 'Dholpur',
            'state' => 'Rajasthan',
            'pincode' => '328001',
            'role' => Role::Vendor,
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(fn () => ['role' => $role]);
    }

    public function superAdmin(): static
    {
        return $this->role(Role::SuperAdmin);
    }

    public function admin(): static
    {
        return $this->role(Role::Admin);
    }

    public function subAdmin(): static
    {
        return $this->state(fn () => ['role' => Role::SubAdmin, 'nick_name' => fake()->firstName()])
            ->afterCreating(fn (User $user) => $user->zones()->attach(Zone::firstOrCreate(['name' => 'Test Zone'])->id));
    }

    public function supervisor(User $owner): static
    {
        return $this->state(fn () => [
            'role' => Role::Supervisor,
            'supervisor_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'onboarded_by' => $owner->id,
        ]);
    }

    public function vendor(User $owner, string $route = '1'): static
    {
        return $this->state(fn () => [
            'role' => Role::Vendor,
            'vendor_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'onboarded_by' => $owner->id,
            'route' => $route,
        ]);
    }

    /** `role` and `onboarded_by` are not fillable, so set them directly. */
    public function newModel(array $attributes = [])
    {
        $model = parent::newModel();
        $model->forceFill($attributes);

        return $model;
    }
}
