<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Models\Device;
use Illuminate\Support\Facades\Auth;

class PushTokenControllerTest extends MobileTestCase
{
    private const string URL = '/api/v1/mobile/push-token';

    public function test_only_a_representatives_token_is_admitted(): void
    {
        Auth::forgetGuards();
        $this->flushHeaders()->putJson(self::URL)->assertUnauthorized();

        $this->signIn($this->logistics);
        $this->putJson(self::URL)->assertUnauthorized();
    }

    public function test_the_token_is_kept_on_the_phone_signed_in_and_taken_from_any_other(): void
    {
        $former = Device::factory()->create(['push_token' => 'ExponentPushToken[shared]']);
        $other = Device::factory()->create(['push_token' => 'ExponentPushToken[other]']);

        $this->putJson(self::URL, ['token' => 'ExponentPushToken[shared]', 'platform' => 'android'])->assertNoContent();

        $this->assertSame('ExponentPushToken[shared]', $this->device->refresh()->push_token);
        $this->assertNull($former->refresh()->push_token);
        $this->assertSame('ExponentPushToken[other]', $other->refresh()->push_token);
    }

    public function test_a_missing_or_long_token_or_another_platform_receives_a_422(): void
    {
        $this->putJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->putJson(self::URL, ['token' => str_repeat('a', 256), 'platform' => 'ios'])
            ->assertUnprocessable()->assertJsonValidationErrors(['token', 'platform']);
    }
}
