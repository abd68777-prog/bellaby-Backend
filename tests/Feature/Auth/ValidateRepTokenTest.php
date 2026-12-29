<?php

namespace Tests\Feature\Auth;

use App\Enums\BlockType;
use App\Enums\SecurityEventKind;
use App\Models\Block;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ValidateRepTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Security events are told to the holders of a permission.
        $this->seed(RolesAndPermissionsSeeder::class);

        Route::middleware(['api', 'auth:rep'])
            ->get('/api/v1/rep-test', fn (Request $request) => ['id' => $request->user()->id]);
    }

    public function test_a_token_of_a_bound_device_signs_the_representative_in(): void
    {
        $device = Device::factory()->create();

        $this->withToken($device->issueToken()->plainTextToken)
            ->get('/api/v1/rep-test')
            ->assertOk()
            ->assertExactJson(['id' => $device->user_id]);
    }

    public function test_an_expired_token_receives_a_401(): void
    {
        $token = Device::factory()->create()->issueToken();
        $token->accessToken->forceFill(['expires_at' => now()->subSecond()])->save();

        $this->withToken($token->plainTextToken)
            ->get('/api/v1/rep-test')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_a_revoked_device_receives_a_401_and_is_recorded(): void
    {
        $device = Device::factory()->revoked()->create();

        $this->withToken($device->issueToken()->plainTextToken)
            ->get('/api/v1/rep-test')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->assertDatabaseHas('security_events', [
            'kind' => SecurityEventKind::UnboundDevice,
            'phone' => $device->user->phone,
            'device_identifier' => $device->identifier,
            'handled_at' => null,
        ]);
    }

    public function test_a_token_without_a_device_receives_a_401(): void
    {
        $token = User::factory()->rep()->create()->createToken('no-device');

        $this->withToken($token->plainTextToken)->get('/api/v1/rep-test')->assertUnauthorized();
    }

    public function test_a_web_users_record_cannot_be_opened_with_a_device_token(): void
    {
        $device = Device::factory()->for(User::factory())->create();

        $this->withToken($device->issueToken()->plainTextToken)->get('/api/v1/rep-test')->assertUnauthorized();
    }

    public function test_a_deactivated_representative_receives_a_403_even_after_the_device_is_revoked(): void
    {
        $device = Device::factory()->revoked()->for(User::factory()->rep()->deactivated())->create();

        $this->withToken($device->issueToken()->plainTextToken)
            ->get('/api/v1/rep-test')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_disabled');
    }

    public function test_a_blocked_device_receives_a_403_and_is_recorded(): void
    {
        $device = Device::factory()->create();
        Block::factory()->create(['type' => BlockType::Device, 'value' => $device->identifier]);

        $this->withToken($device->issueToken()->plainTextToken)
            ->get('/api/v1/rep-test')
            ->assertForbidden()
            ->assertJsonPath('code', 'device_blocked');

        $this->assertDatabaseHas('security_events', [
            'kind' => SecurityEventKind::BlockedAttempt,
            'device_identifier' => $device->identifier,
        ]);
    }

    public function test_a_blocked_phone_receives_a_403(): void
    {
        $device = Device::factory()->create();
        Block::factory()->create(['type' => BlockType::Phone, 'value' => $device->user->phone]);

        $this->withToken($device->issueToken()->plainTextToken)
            ->get('/api/v1/rep-test')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_disabled');
    }
}
