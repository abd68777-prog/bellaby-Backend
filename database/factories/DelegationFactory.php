<?php

namespace Database\Factories;

use App\Models\Delegation;
use App\Models\User;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Delegation>
 */
class DelegationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $today = CarbonImmutable::parse(app(BusinessCalendar::class)->today());

        return [
            'delegator_id' => User::factory(),
            'delegate_id' => User::factory(),
            'starts_on' => $today->toDateString(),
            'ends_on' => $today->addDays(3)->toDateString(),
        ];
    }
}
