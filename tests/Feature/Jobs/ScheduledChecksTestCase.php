<?php

namespace Tests\Feature\Jobs;

use App\Enums\SystemRole;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Today is Wednesday 2027-03-10, noon in Damascus. One person in monitoring is
 * told of every flag.
 */
abstract class ScheduledChecksTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $rep;

    protected User $monitor;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo('2027-03-01 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->rep = User::factory()->rep()->create(['name' => 'سامر']);
        $this->monitor = User::factory()->withRole(SystemRole::Monitoring)->create();
        $this->travelTo('2027-03-10 09:00:00');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function day(string $startedAt, array $attributes = []): AttendanceSession
    {
        return AttendanceSession::factory()->for($this->rep, 'rep')->create(['started_at' => $startedAt, ...$attributes]);
    }

    /**
     * A visit the app sent and has not ended.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function visit(AttendanceSession $day, string $startedAt, array $attributes = []): Visit
    {
        return Visit::factory()->for($this->rep, 'rep')->create([
            'attendance_session_id' => $day->id,
            'started_at' => $startedAt,
            'received_at' => $startedAt,
            ...$attributes,
        ]);
    }

    /**
     * @return list<array{string, string, string}> The type, status and record of each flag.
     */
    protected function flags(): array
    {
        return array_values(Flag::query()->orderBy('id')->get()
            ->map(fn (Flag $flag): array => [$flag->type->value, $flag->status->value, $flag->ref_type->value])
            ->all());
    }
}
