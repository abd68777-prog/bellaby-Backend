<?php

namespace Tests\Feature\Http\Controllers\Devices;

use App\Auth\DeviceTicket;
use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\DeviceChangeRequestStatus;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Block;
use App\Models\Device;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DeviceChangeRequestControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/device-change-requests';

    private User $it;

    private User $rep;

    private Device $oldDevice;

    private DeviceChangeRequest $changeRequest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        // A Thursday, 10:00 in Damascus.
        $this->travelTo(CarbonImmutable::parse('2026-11-26T07:00:00Z'));
        $this->it = User::factory()->withRole(SystemRole::It)->create();
        $this->rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $this->oldDevice = Device::factory()->for($this->rep)->create();
        $this->changeRequest = DeviceChangeRequest::factory()->for($this->rep)->create(['device_identifier' => 'phone-2', 'old_device_id' => $this->oldDevice->id]);
        $this->actingAs($this->it, 'clerk');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function decide(array $input = ['decision' => 'APPROVED']): TestResponse
    {
        return $this->postJson(self::URL."/{$this->changeRequest->id}/decision", $input);
    }

    public function test_a_guest_receives_a_401_and_other_roles_a_403(): void
    {
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->getJson(self::URL)->assertForbidden();
        $this->decide()->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->decide()->assertUnauthorized();
        $this->assertSame(DeviceChangeRequestStatus::Pending, $this->changeRequest->refresh()->status);
    }

    public function test_a_pending_request_shows_its_deadline_and_the_old_phone(): void
    {
        $this->oldDevice->forceFill(['last_sync_at' => now()->subHours(24)])->save();

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.user.id', $this->rep->id)
            ->assertJsonPath('data.0.new_device_id', 'phone-2')
            ->assertJsonPath('data.0.old_device.id', $this->oldDevice->id)
            ->assertJsonPath('data.0.old_device_last_sync_at', now()->subHours(24)->toJSON())
            ->assertJsonPath('data.0.old_device_stale', true)
            ->assertJsonPath('data.0.decided_by', null)
            // Friday does not count.
            ->assertJsonPath('data.0.due_at', '2026-11-28T07:00:00.000000Z');

        $this->oldDevice->forceFill(['last_sync_at' => now()->subHours(23)])->save();
        $this->getJson(self::URL)->assertJsonPath('data.0.old_device_stale', false);

        $this->oldDevice->revoke('Lost');
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.old_device', null)
            ->assertJsonPath('data.0.old_device_last_sync_at', null)
            ->assertJsonPath('data.0.old_device_stale', false);
    }

    public function test_the_pending_ones_come_first_by_deadline_then_the_newest(): void
    {
        $olderPending = DeviceChangeRequest::factory()->create(['created_at' => now()->subHour()]);
        $olderDecided = DeviceChangeRequest::factory()->approved()->create(['created_at' => now()->subDays(5)]);
        $newerDecided = DeviceChangeRequest::factory()->rejected()->create(['created_at' => now()->subDays(2)]);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.id', [$olderPending->id, $this->changeRequest->id, $newerDecided->id, $olderDecided->id]);
        $this->getJson(self::URL.'?status=REJECTED')->assertOk()
            ->assertJsonPath('data.*.id', [$newerDecided->id])
            ->assertJsonPath('data.0.due_at', null);
    }

    public function test_the_list_is_loaded_without_a_query_per_request(): void
    {
        foreach (range(1, 4) as $number) {
            $device = Device::factory()->create();
            DeviceChangeRequest::factory()->for($device->user)->create();
            DeviceChangeRequest::factory()->for($device->user)->rejected()->create(['old_device_id' => $device->id, 'decided_by' => $this->it->id]);
        }

        $this->getJson(self::URL);
        $queries = 0;
        $this->app['db']->listen(function () use (&$queries): void {
            $queries++;
        });
        $this->getJson(self::URL)->assertOk()->assertJsonCount(9, 'data');

        $this->assertLessThanOrEqual(9, $queries);
    }

    public function test_an_approval_moves_the_binding_and_the_session(): void
    {
        $ticket = DeviceTicket::issue($this->rep, 'phone-2', 'Samsung A25', '1.0.0');
        $this->oldDevice->issueToken();

        $this->decide()->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.decided_by.id', $this->it->id)
            ->assertJsonPath('data.decided_at', now()->toJSON())
            ->assertJsonPath('data.due_at', null)
            ->assertJsonPath('data.old_device.id', $this->oldDevice->id)
            ->assertJsonPath('data.old_device.status', 'REVOKED');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame(['phone-2', $this->it->id], [$this->rep->boundDevice()?->identifier, $this->rep->boundDevice()?->approved_by]);
        $this->assertEqualsCanonicalizing(
            [AuditAction::DeviceChangeRequestDecide, AuditAction::DeviceRevoke, AuditAction::DeviceBind],
            AuditLog::query()->pluck('action')->all(),
        );

        $token = $this->getJson('/api/v1/auth/rep/device-change-request?'.http_build_query(['device_token' => $ticket]))->assertOk()->json('data.token');
        $this->assertIsString($token);
    }

    public function test_a_rejection_leaves_the_old_phone_bound(): void
    {
        $this->oldDevice->issueToken();

        $this->decide(['decision' => 'REJECTED', 'reason' => 'الجهاز غير معروف'])->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.reason', 'الجهاز غير معروف')
            ->assertJsonPath('data.old_device.status', 'ACTIVE');

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame($this->oldDevice->id, $this->rep->boundDevice()?->id);
        $this->assertSame(AuditAction::DeviceChangeRequestDecide, AuditLog::query()->sole()->action);
    }

    public function test_a_decided_request_receives_a_409(): void
    {
        $this->decide(['decision' => 'REJECTED', 'reason' => 'x'])->assertOk();

        $this->decide()->assertConflict()->assertJsonPath('code', 'invalid_status');

        $this->assertSame(DeviceChangeRequestStatus::Rejected, $this->changeRequest->refresh()->status);
        $this->assertSame($this->oldDevice->id, $this->rep->boundDevice()?->id);
    }

    public function test_a_phone_that_a_sign_in_bound_meanwhile_keeps_its_session(): void
    {
        $this->oldDevice->revoke('Lost');
        $device = Device::factory()->for($this->rep)->create(['identifier' => 'phone-2']);
        $device->issueToken();

        $this->decide()->assertOk()->assertJsonPath('data.old_device', null);

        $this->assertSame($device->id, $this->rep->boundDevice()?->id);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertNotNull($this->changeRequest->refresh()->session_issued_at);
    }

    public function test_an_approval_for_a_disabled_account_or_a_blocked_phone_receives_a_422(): void
    {
        $block = Block::factory()->create(['type' => BlockType::Device, 'value' => 'phone-2']);
        $this->decide()->assertUnprocessable()->assertJsonValidationErrors('decision');

        $block->forceFill(['lifted_at' => now()])->save();
        $this->rep->forceFill(['deactivated_at' => now()])->save();
        $this->decide()->assertUnprocessable()->assertJsonValidationErrors('decision');

        $this->assertFalse($this->oldDevice->refresh()->isRevoked());
        $this->decide(['decision' => 'REJECTED', 'reason' => 'حساب معطل'])->assertOk();
    }

    public function test_wrong_input_receives_a_422_and_an_unknown_request_a_404(): void
    {
        $this->decide([])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->decide(['decision' => 'PENDING'])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->decide(['decision' => 'REJECTED'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->decide(['decision' => 'REJECTED', 'reason' => ' '])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::URL.'/999999/decision', ['decision' => 'APPROVED'])->assertNotFound();

        $this->assertSame(DeviceChangeRequestStatus::Pending, $this->changeRequest->refresh()->status);
    }
}
