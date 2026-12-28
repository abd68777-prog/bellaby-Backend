<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Auth\DeviceTicket;
use App\Enums\BlockType;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Models\Block;
use App\Models\Device;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class DeviceChangeRequestControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/auth/rep/device-change-request';

    private User $rep;

    private Device $oldDevice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
        Notification::fake();
        $this->rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $this->oldDevice = Device::factory()->for($this->rep)->create();
    }

    private function ticket(string $deviceIdentifier = 'phone-2'): string
    {
        return DeviceTicket::issue($this->rep, $deviceIdentifier, 'Samsung A25', '1.3.0');
    }

    /**
     * @return TestResponse<Response>
     */
    private function getStatus(string $ticket): TestResponse
    {
        return $this->getJson(self::URL.'?'.http_build_query(['device_token' => $ticket]));
    }

    /**
     * What IT's approval will do (BE-10).
     */
    private function approve(): DeviceChangeRequest
    {
        $this->oldDevice->forceFill(['revoked_at' => now()])->save();
        Device::factory()->for($this->rep)->create(['identifier' => 'phone-2']);

        return DeviceChangeRequest::factory()->for($this->rep)->approved()->create(['device_identifier' => 'phone-2']);
    }

    public function test_a_request_is_stored_and_it_is_notified_with_a_201(): void
    {
        $it = User::factory()->withRole(SystemRole::It)->create();
        $formerIt = User::factory()->withRole(SystemRole::It)->deactivated()->create();

        $this->postJson(self::URL, ['device_token' => $this->ticket(), 'note' => 'كسر الشاشة'])->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.token', null)
            ->assertJsonPath('data.session_issued', false);

        $changeRequest = DeviceChangeRequest::query()->sole();
        $this->assertDatabaseHas('device_change_requests', [
            'user_id' => $this->rep->id,
            'device_identifier' => 'phone-2',
            'device_name' => 'Samsung A25',
            'old_device_id' => $this->oldDevice->id,
            'note' => 'كسر الشاشة',
        ]);
        Notification::assertSentTo($it, fn (UserNotification $notification): bool => $notification->type === NotificationType::DeviceChangeRequested
            && $notification->refId === $changeRequest->id);
        Notification::assertNotSentTo([$formerIt, $this->rep], UserNotification::class);
    }

    public function test_a_second_request_receives_a_409_with_the_pending_one(): void
    {
        DeviceChangeRequest::factory()->for($this->rep)->create();

        $this->postJson(self::URL, ['device_token' => $this->ticket()])->assertConflict()
            ->assertJsonPath('code', 'device_change_pending')
            ->assertJsonPath('request.status', 'PENDING');

        $this->assertDatabaseCount('device_change_requests', 1);
    }

    public function test_a_rejected_phone_may_be_requested_again(): void
    {
        DeviceChangeRequest::factory()->for($this->rep)->rejected()->create(['device_identifier' => 'phone-2']);

        $this->postJson(self::URL, ['device_token' => $this->ticket()])->assertCreated();
        $this->getStatus($this->ticket())->assertOk()->assertJsonPath('data.status', 'PENDING');
    }

    public function test_a_token_that_does_not_work_receives_a_422_and_a_404(): void
    {
        $expired = $this->ticket();
        $foreign = Crypt::encryptString('{"user_id":1}');
        $this->travel(7)->days();
        $this->travel(1)->seconds();

        foreach ([$expired, $foreign, 'forged'] as $ticket) {
            $this->postJson(self::URL, ['device_token' => $ticket])->assertUnprocessable()->assertJsonValidationErrors('device_token');
            $this->getStatus($ticket)->assertNotFound();
        }

        $this->postJson(self::URL)->assertUnprocessable();
        $this->getJson(self::URL)->assertNotFound();
        $this->getJson(self::URL.'?device_token[]=x')->assertNotFound();
    }

    public function test_a_blocked_or_already_bound_phone_cannot_be_requested(): void
    {
        $this->postJson(self::URL, ['device_token' => $this->ticket($this->oldDevice->identifier)])->assertUnprocessable();

        Block::factory()->create(['type' => BlockType::Device, 'value' => 'phone-2']);
        $this->postJson(self::URL, ['device_token' => $this->ticket()])->assertUnprocessable();

        $this->assertDatabaseCount('device_change_requests', 0);
    }

    public function test_the_status_before_a_request_receives_a_404(): void
    {
        DeviceChangeRequest::factory()->for($this->rep)->create(['device_identifier' => 'phone-3']);

        $this->getStatus($this->ticket())->assertNotFound();
    }

    public function test_a_rejection_shows_its_reason(): void
    {
        DeviceChangeRequest::factory()->for($this->rep)->rejected()->create(['device_identifier' => 'phone-2']);

        $this->getStatus($this->ticket())->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.reason', 'Unknown phone')
            ->assertJsonPath('data.token', null);
    }

    public function test_an_approval_hands_the_session_over_once(): void
    {
        $ticket = $this->ticket();
        $this->approve();

        $token = $this->getStatus($ticket)->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.session_issued', false)
            ->assertJsonPath('data.user.id', $this->rep->id)
            ->json('data.token');

        $this->getStatus($ticket)->assertOk()
            ->assertJsonPath('data.token', null)
            ->assertJsonPath('data.user', null)
            ->assertJsonPath('data.session_issued', true);
        $this->withToken($token)->postJson('/api/v1/auth/rep/logout')->assertNoContent();
    }

    public function test_an_approval_gives_no_session_to_a_barred_or_replaced_phone(): void
    {
        $ticket = $this->ticket();
        $this->approve();

        $block = Block::factory()->create(['type' => BlockType::Device, 'value' => 'phone-2']);
        $this->getStatus($ticket)->assertOk()->assertJsonPath('data.token', null)->assertJsonPath('data.session_issued', false);

        $block->forceFill(['lifted_at' => now()])->save();
        $this->rep->boundDevice()?->forceFill(['revoked_at' => now()])->save();
        $this->getStatus($ticket)->assertOk()->assertJsonPath('data.token', null);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_past_approval_is_not_the_status_of_a_new_token(): void
    {
        $this->approve();
        $this->travel(1)->days();

        $this->getStatus($this->ticket())->assertNotFound();
    }
}
