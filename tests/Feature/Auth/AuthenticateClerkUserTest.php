<?php

namespace Tests\Feature\Auth;

use App\Enums\BlockType;
use App\Enums\SecurityEventKind;
use App\Enums\SystemRole;
use App\Models\Block;
use App\Models\SecurityEvent;
use App\Models\User;
use Clerk\Backend\Helpers\Jwks\TokenTypes;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ClerkInstance;
use Tests\TestCase;

class AuthenticateClerkUserTest extends TestCase
{
    use RefreshDatabase;

    private ClerkInstance $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        // Security events are told to the holders of a permission.
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->clerk = new ClerkInstance;

        Route::middleware(['api', 'auth:clerk'])
            ->get('/api/v1/clerk-test', fn (Request $request) => ['id' => $request->user()->id]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(string $token): TestResponse
    {
        Auth::forgetGuards();

        return $this->withToken($token)->get('/api/v1/clerk-test');
    }

    public function test_a_provisioned_user_is_matched_by_email_once_then_by_clerk_account(): void
    {
        $user = User::factory()->create(['email' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'Amal@Example.com');

        $this->send($this->clerk->token('user_1'))->assertOk()->assertExactJson(['id' => $user->id]);
        $this->send($this->clerk->token('user_1'))->assertOk()->assertExactJson(['id' => $user->id]);

        $this->assertSame('user_1', $user->refresh()->clerk_user_id);
        // One request for the keys and one for the email, not one per call.
        Http::assertSentCount(2);
    }

    public function test_an_email_nobody_added_receives_a_403_and_is_recorded_once(): void
    {
        $this->clerk->addUser('user_1', 'stranger@example.com');

        $this->send($this->clerk->token('user_1'))->assertForbidden()->assertJsonPath('code', 'account_not_provisioned');
        $this->send($this->clerk->token('user_1'))->assertForbidden();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('security_events', 1);
        $this->assertDatabaseHas('security_events', [
            'kind' => SecurityEventKind::UnknownEmail,
            'email' => 'stranger@example.com',
            'ip' => '127.0.0.1',
            'handled_at' => null,
        ]);
    }

    public function test_it_is_told_of_a_refused_attempt_once_unless_a_block_refused_it(): void
    {
        $it = User::factory()->withRole(SystemRole::It)->create();
        $left = User::factory()->withRole(SystemRole::It)->create(['deactivated_at' => now()]);
        $other = User::factory()->withRole(SystemRole::Executive)->create();
        Block::factory()->create(['type' => BlockType::Email, 'value' => 'blocked@example.com']);
        $this->clerk->addUser('user_1', 'stranger@example.com');
        $this->clerk->addUser('user_2', 'blocked@example.com');

        foreach (['user_1', 'user_1', 'user_2'] as $account) {
            $this->send($this->clerk->token($account))->assertForbidden();
        }

        $told = $it->notifications()->sole();
        $event = SecurityEvent::query()->where('kind', SecurityEventKind::UnknownEmail)->sole();
        $this->assertSame(['security_event', $event->id, 'بريد غير مضاف: stranger@example.com'], [$told->type, $told->data['ref_id'], $told->data['body']]);
        $this->assertSame([0, 0], [$left->notifications()->count(), $other->notifications()->count()]);
    }

    public function test_an_unverified_email_never_opens_the_account_that_has_it(): void
    {
        User::factory()->create(['email' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com', status: 'unverified');

        $this->send($this->clerk->token('user_1'))->assertForbidden()->assertJsonPath('code', 'account_not_provisioned');
    }

    public function test_an_email_that_differs_by_an_accent_never_opens_the_account(): void
    {
        User::factory()->create(['email' => 'jose@example.com']);
        $this->clerk->addUser('user_1', 'josé@example.com');

        $this->send($this->clerk->token('user_1'))->assertForbidden()->assertJsonPath('code', 'account_not_provisioned');
    }

    public function test_a_representatives_record_cannot_be_opened_through_clerk(): void
    {
        User::factory()->rep()->create(['email' => 'rep@example.com']);
        $this->clerk->addUser('user_1', 'rep@example.com');

        $this->send($this->clerk->token('user_1'))->assertForbidden()->assertJsonPath('code', 'account_not_provisioned');
    }

    public function test_a_blocked_email_receives_a_403_and_the_attempt_needs_no_handling(): void
    {
        User::factory()->create(['email' => 'amal@example.com']);
        Block::factory()->create(['type' => BlockType::Email, 'value' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com');
        $this->freezeSecond();

        $this->send($this->clerk->token('user_1'))->assertForbidden()->assertJsonPath('code', 'email_blocked');

        $this->assertDatabaseHas('security_events', [
            'kind' => SecurityEventKind::BlockedAttempt,
            'email' => 'amal@example.com',
            'handled_at' => now(),
        ]);
    }

    public function test_a_lifted_block_lets_the_user_in_again(): void
    {
        User::factory()->create(['email' => 'amal@example.com']);
        Block::factory()->lifted()->create(['type' => BlockType::Email, 'value' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com');

        $this->send($this->clerk->token('user_1'))->assertOk();
    }

    public function test_a_deactivated_user_receives_a_403(): void
    {
        User::factory()->deactivated()->create(['email' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com');

        $this->send($this->clerk->token('user_1'))->assertForbidden()->assertJsonPath('code', 'account_disabled');
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[DataProvider('invalidTokens')]
    public function test_an_invalid_token_receives_a_401(array $claims, ?string $signedBy = null, string $category = TokenTypes::SESSION_TOKEN_CATEGORY): void
    {
        User::factory()->create(['email' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com');

        $this->send($this->clerk->token('user_1', $claims, $signedBy, $category))
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function invalidTokens(): array
    {
        return [
            'expired' => [['iat' => time() - 120, 'exp' => time() - 60]],
            'signed by someone else' => [[], 'attacker'],
            'issued to another website' => [['azp' => 'https://evil.example.com']],
            'session not completed' => [['sts' => 'pending']],
            'not a session token' => [[], null, TokenTypes::JWT_TEMPLATE_CATEGORY],
        ];
    }

    public function test_text_that_is_not_a_token_receives_a_401_without_calling_clerk(): void
    {
        $this->send('not-a-token')->assertUnauthorized();
        $this->send('a.b.c')->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_a_rotated_signing_key_is_picked_up_but_unknown_keys_do_not_flood_clerk(): void
    {
        $user = User::factory()->create(['email' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com');
        $this->send($this->clerk->token('user_1'))->assertOk();

        $this->clerk->keyId = 'ins_rotated';
        $this->send($this->clerk->token('user_1'))->assertOk()->assertExactJson(['id' => $user->id]);
        $this->assertSame(2, $this->clerk->jwksRequests);

        $this->clerk->keyId = 'ins_forged';
        $this->send($this->clerk->token('user_1'))->assertUnauthorized();
        $this->send($this->clerk->token('user_1'))->assertUnauthorized();
        $this->assertSame(2, $this->clerk->jwksRequests);
    }

    public function test_a_clerk_outage_receives_a_503_instead_of_signing_the_user_out(): void
    {
        $this->clerk->isDown = true;
        Log::shouldReceive('error')->once()->withArgs(fn (string $message): bool => $message === 'Clerk did not answer.');

        $this->send($this->clerk->token('user_1'))->assertServiceUnavailable()->assertJsonPath('code', 'server_error');
    }

    public function test_the_first_request_of_a_session_is_the_users_last_sign_in(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['email' => 'amal@example.com']);
        $this->clerk->addUser('user_1', 'amal@example.com');
        $signedInAt = now();

        $this->send($this->clerk->token('user_1', ['sid' => 'sess_1']))->assertOk();
        $this->travel(10)->seconds();
        $this->send($this->clerk->token('user_1', ['sid' => 'sess_1']))->assertOk();
        $this->assertTrue($user->refresh()->last_login_at?->equalTo($signedInAt));

        $this->send($this->clerk->token('user_1', ['sid' => 'sess_2']))->assertOk();
        $this->assertTrue($user->refresh()->last_login_at?->equalTo(now()));
    }
}
