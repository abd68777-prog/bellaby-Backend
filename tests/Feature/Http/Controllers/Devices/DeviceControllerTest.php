<?php

namespace Tests\Feature\Http\Controllers\Devices;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DeviceControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/devices';

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
        $this->it = User::factory()->withRole(SystemRole::It)->create();
        $this->actingAs($this->it, 'clerk');
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $device = Device::factory()->create();
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');

        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL."/{$device->id}/revoke", ['reason' => 'x'])->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL."/{$device->id}/revoke", ['reason' => 'x'])->assertUnauthorized();
        $this->assertFalse($device->refresh()->isRevoked());
    }

    public function test_the_devices_are_listed_newest_first(): void
    {
        $old = Device::factory()->revoked()->create(['bound_at' => now()->subDay()]);
        $new = Device::factory()->create();
        $new->forceFill(['approved_by' => $this->it->id])->save();

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.id', [$new->id, $old->id])
            ->assertJsonPath('data.0.status', 'ACTIVE')
            ->assertJsonPath('data.0.user.id', $new->user_id)
            ->assertJsonPath('data.0.device_id', $new->identifier)
            ->assertJsonPath('data.0.approved_by.id', $this->it->id)
            ->assertJsonPath('data.1.status', 'REVOKED')
            ->assertJsonPath('data.1.approved_by', null)
            ->assertJsonPath('data.1.revoke_reason', 'Lost');
    }

    public function test_the_list_is_loaded_without_a_query_per_device(): void
    {
        Device::factory()->count(5)->create(['approved_by' => $this->it->id]);
        $this->getJson(self::URL);

        $this->expectsDatabaseQueryCount(4);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(5, 'data');
    }

    public function test_the_filters_narrow_the_list(): void
    {
        $synced = Device::factory()->for(User::factory()->rep()->state(['name' => 'سامر']))->create(['bound_at' => now()->subDays(9)]);
        $synced->forceFill(['last_sync_at' => now()->subHours(2)])->save();
        $silent = Device::factory()->create(['bound_at' => now()->subHours(48), 'name' => 'Nokia']);
        $revoked = Device::factory()->revoked()->create(['identifier' => 'phone-9']);

        foreach ([
            'status=ACTIVE' => [$silent, $synced],
            'status=REVOKED' => [$revoked],
            'stale_hours=48' => [$silent],
            'stale_hours=2' => [$silent, $synced],
            'user_id='.$synced->user_id => [$synced],
            'q='.urlencode('سام') => [$synced],
            'q=nokia' => [$silent],
            'q=phone-9' => [$revoked],
            'q=nokia&status=REVOKED' => [],
        ] as $query => $expected) {
            $this->getJson(self::URL.'?'.$query)->assertOk()->assertJsonPath('data.*.id', array_map(fn (Device $device): int => $device->id, $expected));
        }
    }

    public function test_a_revoked_phone_loses_its_session(): void
    {
        $device = Device::factory()->create();
        $device->issueToken();

        $this->postJson(self::URL."/{$device->id}/revoke", ['reason' => 'ضاع الجهاز'])->assertOk()
            ->assertJsonPath('data.status', 'REVOKED')
            ->assertJsonPath('data.revoke_reason', 'ضاع الجهاز')
            ->assertJsonPath('data.revoked_at', now()->toJSON());

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $log = AuditLog::query()->sole();
        $this->assertSame([AuditAction::DeviceRevoke, $device->id, $this->it->id], [$log->action, $log->entity_id, $log->user_id]);
    }

    public function test_a_second_revocation_receives_a_409_with_the_first(): void
    {
        $device = Device::factory()->create();
        $this->postJson(self::URL."/{$device->id}/revoke", ['reason' => 'ضاع الجهاز'])->assertOk();

        $this->postJson(self::URL."/{$device->id}/revoke", ['reason' => 'تلف'])->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'REVOKED')
            ->assertJsonPath('changed_by', ['id' => $this->it->id, 'name' => $this->it->name])
            ->assertJsonPath('changed_at', now()->toJSON());

        $this->assertSame('ضاع الجهاز', $device->refresh()->revoke_reason);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    /**
     * The contract names neither answer for these operations.
     */
    public function test_wrong_input_receives_a_422_and_an_unknown_device_a_404(): void
    {
        $this->withoutContractCheck();
        $device = Device::factory()->create();

        $this->postJson(self::URL."/{$device->id}/revoke")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::URL."/{$device->id}/revoke", ['reason' => str_repeat('x', 1001)])->assertUnprocessable();
        $this->postJson(self::URL.'/999999/revoke', ['reason' => 'x'])->assertNotFound();
        $this->getJson(self::URL.'?status=LOST&stale_hours=-1')->assertUnprocessable()->assertJsonValidationErrors(['status', 'stale_hours']);

        $this->assertFalse($device->refresh()->isRevoked());
    }
}
