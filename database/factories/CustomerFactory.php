<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agent_id' => Agent::factory(),
            'name' => fake()->unique()->company(),
            'governorate_id' => Governorate::factory(),
            'phone' => fake()->numerify('+9639########'),
            'address' => fake()->streetAddress(),
            'created_by' => User::factory(),
        ];
    }
}
