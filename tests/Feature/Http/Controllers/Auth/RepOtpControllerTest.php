<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Enums\BlockType;
use App\Enums\SystemRole;
use App\Models\Block;
use App\Models\Device;
use App\Models\DeviceChangeRequest;
use App\Models\OtpCode;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\Otp\OtpSender;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Tests\Fixtures\CapturingOtpSender;
use Tests\TestCase;

class RepOtpControllerTest extends TestCase
{
    use RefreshDatabase;

    private CapturingOtpSender $sender;

    private User $rep;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->freezeSecond();
        $this->sender = new CapturingOtpSender;
        $this->app->instance(OtpSender::class, $this->sender);
        $this->rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
    }

    /**
     * @return TestResponse<Response>
     */
    private function requestCode(?string $phone = null): TestResponse
    {
        return $this->postJson('/api/v1/auth/rep/otp/request', ['phone' => $phone ?? $this->rep->phone]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<Response>
     */
    private function verify(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/rep/otp/verify', [
            'phone' => $this->rep->phone,
            'code' => $this->sender->sent === [] ? '000000' : $this->sender->lastCode(),
            'device_id' => 'phone-1',
            'device_name' => 'Samsung A15',
            'app_version' => '1.3.0',
            ...$overrides,
        ]);
    }

    private function wrongCode(): string
    {
        return $this->sender->lastCode() === '111111' ? '222222' : '111111';
    }

    public function test_a_representative_receives_a_code_with_a_202(): void
    {
        $this->requestCode()->assertStatus(202)->assertExactJson(['resend_after_seconds' => 60, 'expires_in_seconds' => 300]);

        $this->assertSame($this->rep->phone, $this->sender->sent[0]['phone']);
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $this->sender->lastCode());
        $this->assertDatabaseMissing('otp_codes', ['code_hash' => $this->sender->lastCode()]);
    }

    public function test_a_phone_that_is_no_representatives_receives_a_404(): void
    {
        $webUser = User::factory()->create(['phone' => '+963944000001']);

        foreach ([$webUser->phone, '+963944000002'] as $phone) {
            $this->requestCode($phone)->assertNotFound()->assertJsonPath('code', 'phone_not_registered');
        }

        $this->assertSame([], $this->sender->sent);
    }

    public function test_a_second_code_within_60_seconds_receives_a_429(): void
    {
        $this->requestCode()->assertStatus(202);
        $this->travel(45)->seconds();

        $this->requestCode()->assertTooManyRequests()->assertHeader('Retry-After', '15')->assertJsonPath('code', 'too_many_requests');

        $this->travel(15)->seconds();
        $this->requestCode()->assertStatus(202);
    }

    public function test_a_sixth_code_within_an_hour_receives_a_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->requestCode()->assertStatus(202);
            $this->travel(2)->minutes();
        }

        $this->requestCode()->assertTooManyRequests()->assertHeader('Retry-After', '3000');

        $this->travel(50)->minutes();
        $this->requestCode()->assertStatus(202);
    }

    public function test_a_code_that_was_not_sent_does_not_count_and_receives_a_503(): void
    {
        $this->sender->failure = new ServiceUnavailableHttpException;
        $this->requestCode()->assertServiceUnavailable();

        $this->sender->failure = null;
        $this->requestCode()->assertStatus(202);
    }

    public function test_an_invalid_phone_receives_a_422(): void
    {
        foreach (['0944123456', '+96394412345a', '+1234567', "+963944123456\n1", null] as $phone) {
            $this->postJson('/api/v1/auth/rep/otp/request', ['phone' => $phone])->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
    }

    public function test_the_first_sign_in_binds_the_phone_and_opens_a_session(): void
    {
        $this->requestCode();

        $response = $this->verify()->assertOk()
            ->assertJsonPath('device_bound_now', true)
            ->assertJsonPath('user.id', $this->rep->id)
            ->assertJsonPath('user.role.key', 'rep')
            ->assertJsonPath('user.badges.unread_notifications', 0);

        $this->assertContains('leaves.create', $response->json('user.permissions'));
        $this->assertDatabaseHas('devices', ['user_id' => $this->rep->id, 'identifier' => 'phone-1', 'name' => 'Samsung A15', 'app_version' => '1.3.0']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'device.bind', 'user_id' => $this->rep->id]);

        Auth::forgetGuards();
        $this->withToken($response->json('token'))->postJson('/api/v1/auth/rep/logout')->assertNoContent();
    }

    public function test_the_bound_phone_signs_in_again_with_one_session(): void
    {
        Device::factory()->for($this->rep)->create(['identifier' => 'phone-1'])->issueToken();
        $this->requestCode();

        $this->verify(['app_version' => '1.4.0', 'device_name' => null])->assertOk()->assertJsonPath('device_bound_now', false);

        $this->assertDatabaseCount('devices', 1);
        $this->assertDatabaseHas('devices', ['app_version' => '1.4.0', 'name' => 'Samsung A15']);
        $this->assertSame(1, PersonalAccessToken::query()->count());
    }

    public function test_another_phone_receives_a_403_with_a_device_token(): void
    {
        Device::factory()->for($this->rep)->create();
        DeviceChangeRequest::factory()->for($this->rep)->rejected()->create(['device_identifier' => 'phone-1']);
        $this->requestCode();

        $response = $this->verify()->assertForbidden()
            ->assertJsonPath('code', 'device_not_authorized')
            ->assertJsonPath('change_request_status', 'REJECTED');

        $this->assertNotEmpty($response->json('device_token'));
        $this->assertDatabaseCount('devices', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('security_events', ['kind' => 'UNBOUND_DEVICE', 'phone' => $this->rep->phone, 'device_identifier' => 'phone-1']);
    }

    public function test_a_code_works_once(): void
    {
        $this->requestCode();
        $this->verify()->assertOk();

        $this->verify()->assertUnauthorized()->assertJsonPath('code', 'otp_expired')->assertJsonPath('attempts_left', null);
    }

    public function test_a_code_expires_after_five_minutes(): void
    {
        $this->requestCode();
        $this->travel(300)->seconds();

        $this->verify()->assertUnauthorized()->assertJsonPath('code', 'otp_expired');
    }

    public function test_a_new_code_replaces_the_last_one(): void
    {
        $this->requestCode();
        $first = $this->sender->lastCode();
        $this->travel(1)->minutes();
        $this->requestCode();

        if ($first !== $this->sender->lastCode()) {
            $this->verify(['code' => $first])->assertUnauthorized()->assertJsonPath('code', 'otp_invalid');
        }

        $this->verify()->assertOk();
    }

    public function test_the_fifth_wrong_code_receives_a_429_and_ends_the_code(): void
    {
        $this->requestCode();
        $this->travel(20)->seconds();
        $wrong = $this->wrongCode();

        foreach ([4, 3, 2, 1] as $left) {
            $this->verify(['code' => $wrong])->assertUnauthorized()->assertJsonPath('code', 'otp_invalid')->assertJsonPath('attempts_left', $left);
        }

        $this->verify(['code' => $wrong])->assertTooManyRequests()
            ->assertJsonPath('code', 'otp_attempts_exceeded')
            ->assertHeader('Retry-After', '40');
        $this->verify()->assertUnauthorized()->assertJsonPath('code', 'otp_expired');
    }

    public function test_an_unknown_phone_and_one_without_a_code_get_the_same_401(): void
    {
        foreach ([$this->rep->phone, '+963944000002'] as $phone) {
            $this->verify(['phone' => $phone])->assertUnauthorized()->assertJsonPath('code', 'otp_expired');
        }
    }

    public function test_a_barred_representative_receives_a_403_and_no_phone_is_bound(): void
    {
        $this->requestCode();
        Block::factory()->create(['type' => BlockType::Device, 'value' => 'phone-1']);
        $this->verify()->assertForbidden()->assertJsonPath('code', 'device_blocked')->assertJsonPath('device_token', null);

        $this->travel(1)->minutes();
        $this->requestCode();
        $this->rep->forceFill(['deactivated_at' => now()])->save();
        $this->verify(['device_id' => 'phone-2'])->assertForbidden()->assertJsonPath('code', 'account_disabled');

        $this->assertDatabaseCount('devices', 0);
    }

    public function test_a_wrong_code_does_not_tell_that_the_account_is_disabled(): void
    {
        $this->requestCode();
        $this->rep->forceFill(['deactivated_at' => now()])->save();

        $this->verify(['code' => $this->wrongCode()])->assertUnauthorized()->assertJsonPath('code', 'otp_invalid');
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidFields(): array
    {
        return [
            'a short code' => ['code', '12345'],
            'a numeric code' => ['code', 123456],
            'no device' => ['device_id', null],
            'a long device' => ['device_id', str_repeat('a', 101)],
            'a long device name' => ['device_name', str_repeat('a', 101)],
            'no version' => ['app_version', null],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_an_invalid_field_receives_a_422(string $field, mixed $value): void
    {
        $this->verify([$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_old_codes_are_pruned(): void
    {
        $this->requestCode();
        $this->travel(25)->hours();
        $this->requestCode();

        $this->artisan('model:prune', ['--model' => [OtpCode::class]]);

        $this->assertDatabaseCount('otp_codes', 1);
    }
}
