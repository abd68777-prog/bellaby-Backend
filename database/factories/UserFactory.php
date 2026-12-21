<?php

namespace Database\Factories;

use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * A web user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'type' => UserType::Web,
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    /**
     * A field representative, who signs in with a phone.
     */
    public function rep(): static
    {
        return $this->state(fn (): array => [
            'type' => UserType::Rep,
            'email' => null,
            'phone' => fake()->unique()->numerify('+9639########'),
        ]);
    }

    public function withRole(SystemRole $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role));
    }

    public function deactivated(): static
    {
        return $this->state(fn (): array => ['deactivated_at' => now()]);
    }
}
