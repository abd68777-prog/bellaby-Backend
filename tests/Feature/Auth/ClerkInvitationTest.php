<?php

namespace Tests\Feature\Auth;

use App\Actions\SaveUser;
use App\Actions\SetUserActivation;
use App\Enums\UserType;
use App\Jobs\SyncClerkInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClerkInvitationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{id: string, email_address: string}> */
    private array $pending = [];

    /** @var list<string> */
    private array $signedUp = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.clerk.secret_key' => 'sk_test_fake', 'services.clerk.invitation_url' => 'https://app.example.com/sign-up']);
        Http::fake([
            'api.clerk.com/v1/users*' => fn (Request $request) => Http::response(
                in_array($request->data()['email_address'], $this->signedUp, true) ? [['id' => 'user_1']] : [],
            ),
            'api.clerk.com/v1/invitations?*' => fn () => Http::response($this->pending),
            'api.clerk.com/v1/invitations*' => Http::response(['id' => 'inv_new']),
        ]);
    }

    public function test_a_new_web_account_is_invited_to_the_frontends_page(): void
    {
        $this->create(['email' => 'amal@example.com']);

        $this->assertSame([['email_address' => 'amal@example.com', 'redirect_url' => 'https://app.example.com/sign-up']], $this->sent('/invitations'));
    }

    public function test_a_representative_or_an_email_with_a_clerk_account_is_not_invited(): void
    {
        app(SaveUser::class)->handle(new User, ['name' => 'سامر', 'type' => UserType::Rep, 'phone' => '+963933000111']);
        Http::assertNothingSent();

        $this->signedUp = ['amal@example.com'];
        $this->create(['email' => 'amal@example.com']);

        $this->assertSame([], $this->sent('/invitations'));
    }

    public function test_a_new_email_withdraws_the_old_invitation_and_sends_another(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        // `query` also returns an address that merely contains the one asked for.
        $this->pending = [['id' => 'inv_old', 'email_address' => 'old@example.com'], ['id' => 'inv_other', 'email_address' => 'very-old@example.com']];

        app(SaveUser::class)->handle($user, ['email' => 'new@example.com']);

        $this->assertCount(1, $this->sent('/invitations/inv_old/revoke'));
        $this->assertSame([], $this->sent('/invitations/inv_other/revoke'));
        $this->assertSame('new@example.com', $this->sent('/invitations')[0]['email_address']);
    }

    public function test_closing_an_account_withdraws_its_invitation_and_reopening_sends_one(): void
    {
        $user = User::factory()->create(['email' => 'amal@example.com']);
        $this->pending = [['id' => 'inv_1', 'email_address' => 'amal@example.com']];

        app(SetUserActivation::class)->deactivate($user, 'x');

        $this->assertCount(1, $this->sent('/invitations/inv_1/revoke'));
        $this->assertSame([], $this->sent('/invitations'));

        app(SetUserActivation::class)->activate($user->refresh());

        $this->assertCount(1, $this->sent('/invitations'));
    }

    public function test_a_linked_account_is_invited_only_once_its_email_changes(): void
    {
        $user = User::factory()->create(['email' => 'amal@example.com', 'clerk_user_id' => 'user_1']);

        app(SetUserActivation::class)->deactivate($user, 'x');
        app(SetUserActivation::class)->activate($user->refresh());
        $this->artisan('app:invite-user', ['email' => 'amal@example.com'])->assertFailed();

        Http::assertNothingSent();

        // A new email unlinks the account, so its owner signs up again.
        app(SaveUser::class)->handle($user->refresh(), ['email' => 'new@example.com']);

        $this->assertSame('new@example.com', $this->sent('/invitations')[0]['email_address']);
    }

    public function test_saving_an_account_only_queues_the_invitation(): void
    {
        Queue::fake();

        $user = $this->create(['email' => 'amal@example.com']);

        Queue::assertPushed(SyncClerkInvitation::class, fn (SyncClerkInvitation $job): bool => $job->userId === $user->id);
        Http::assertNothingSent();
    }

    public function test_without_a_clerk_key_nothing_is_sent(): void
    {
        config(['services.clerk.secret_key' => null]);

        $this->create(['email' => 'amal@example.com']);

        Http::assertNothingSent();
        $this->artisan('app:invite-user', ['email' => 'amal@example.com'])->assertFailed();
    }

    public function test_an_invitation_is_sent_again_by_command(): void
    {
        User::factory()->create(['email' => 'amal@example.com']);
        $this->pending = [['id' => 'inv_1', 'email_address' => 'amal@example.com']];

        $this->artisan('app:invite-user', ['email' => 'Amal@Example.com'])->assertSuccessful();
        $this->artisan('app:invite-user', ['email' => 'nobody@example.com'])->assertFailed();

        $this->assertCount(1, $this->sent('/invitations/inv_1/revoke'));
        $this->assertCount(1, $this->sent('/invitations'));
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function create(array $fields): User
    {
        return app(SaveUser::class)->handle(new User, ['name' => 'أمل', 'type' => UserType::Web, ...$fields]);
    }

    /**
     * The bodies posted to a path.
     *
     * @return list<array<string, mixed>>
     */
    private function sent(string $path): array
    {
        return Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && $request->url() === "https://api.clerk.com/v1{$path}")
            ->map(fn (array $pair): array => $pair[0]->data())
            ->values()
            ->all();
    }
}
