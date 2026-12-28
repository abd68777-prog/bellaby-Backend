<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Models\Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RepLogoutControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_logging_out_ends_only_this_session_with_a_204(): void
    {
        $device = Device::factory()->create(['push_token' => 'ExponentPushToken[a]']);
        $other = Device::factory()->create(['push_token' => 'ExponentPushToken[b]']);
        $other->issueToken();
        $token = $device->issueToken()->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/rep/logout')->assertNoContent();

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/rep/logout')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('devices', ['id' => $device->id, 'push_token' => null, 'revoked_at' => null]);
        $this->assertDatabaseHas('devices', ['id' => $other->id, 'push_token' => 'ExponentPushToken[b]']);
    }

    public function test_a_blocked_account_receives_a_403(): void
    {
        $device = Device::factory()->create();
        $device->user->forceFill(['deactivated_at' => now()])->save();

        $this->withToken($device->issueToken()->plainTextToken)->postJson('/api/v1/auth/rep/logout')
            ->assertForbidden()->assertJsonPath('code', 'account_disabled');
    }
}
