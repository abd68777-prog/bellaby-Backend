<?php

namespace Database\Factories;

use App\Enums\LeaveStatus;
use App\Models\Leave;
use App\Models\User;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Leave>
 */
class LeaveFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tomorrow = CarbonImmutable::parse(app(BusinessCalendar::class)->today())->addDay();

        return [
            'user_id' => User::factory(),
            'approver_id' => User::factory(),
            'from_date' => $tomorrow->toDateString(),
            'to_date' => $tomorrow->addDay()->toDateString(),
            'status' => LeaveStatus::Pending,
            'created_at' => now(),
        ];
    }
}
