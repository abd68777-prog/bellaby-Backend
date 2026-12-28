<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Agent;
use App\Models\Governorate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreateDemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.clerk.secret_key' => 'sk_test_demo']);
        Queue::fake();
    }

    public function test_each_web_role_gets_an_account_here_and_in_clerk(): void
    {
        $governorate = Governorate::factory()->create();
        Http::fake(['*' => Http::response([])]);

        $this->artisan('app:create-demo-accounts')
            ->expectsOutputToContain('424242')
            ->assertSuccessful();

        $this->assertSame(11, User::query()->count());

        foreach (SystemRole::cases() as $role) {
            if ($role->platform() === UserType::Web) {
                $user = User::query()->where('email', "demo.{$role->value}+clerk_test@example.com")->sole();
                $this->assertTrue($user->hasRole($role));
                Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
                    && $request->data() === ['email_address' => [$user->email]]);
            }
        }

        $agent = User::query()->whereNotNull('agent_id')->sole();
        $this->assertTrue($agent->hasRole(SystemRole::Agent));
        $this->assertSame([$governorate->id], $agent->agent?->governorates->modelKeys());
        $this->assertSame([$governorate->id], User::role(SystemRole::Supervisor->value, config()->string('auth.defaults.guard'))->sole()->governorates->modelKeys());
    }

    public function test_running_again_leaves_the_accounts_as_they_are(): void
    {
        Http::fake(['*' => Http::response([])]);
        $this->artisan('app:create-demo-accounts')->assertSuccessful();

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([['id' => 'user_demo']])]);
        $this->artisan('app:create-demo-accounts')->assertSuccessful();

        $this->assertSame([11, 1], [User::query()->count(), Agent::query()->count()]);
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
    }

    public function test_a_representative_is_made_only_when_a_number_is_given(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->artisan('app:create-demo-accounts', ['--rep-phone' => '+963933000111'])->assertSuccessful();
        $this->artisan('app:create-demo-accounts', ['--rep-phone' => '+963933000111'])->assertSuccessful();

        $rep = User::query()->where('type', UserType::Rep)->sole();
        $this->assertSame('+963933000111', $rep->phone);
        $this->assertTrue($rep->hasRole(SystemRole::Rep));
    }

    public function test_it_refuses_a_shared_server_a_live_key_and_a_bad_number(): void
    {
        $this->artisan('app:create-demo-accounts', ['--rep-phone' => '0933'])->assertFailed();

        config(['services.clerk.secret_key' => 'sk_live_demo']);
        $this->artisan('app:create-demo-accounts')->expectsOutputToContain('sk_test_')->assertFailed();

        config(['services.clerk.secret_key' => null]);
        $this->artisan('app:create-demo-accounts')->expectsOutputToContain('not configured')->assertFailed();

        config(['services.clerk.secret_key' => 'sk_test_demo']);

        foreach (['staging', 'production'] as $environment) {
            $this->app['env'] = $environment;
            $this->artisan('app:create-demo-accounts')->expectsOutputToContain('APP_ENV')->assertFailed();
        }

        $this->assertSame(0, User::query()->count());
        Http::assertNothingSent();
    }

    public function test_it_stops_and_says_why_clerk_refused(): void
    {
        Http::fake(['*' => fn (Request $request) => $request->method() === 'POST'
            ? Http::response(['errors' => [['message' => 'taken', 'long_message' => 'That email address is taken.']]], 422)
            : Http::response([])]);

        $this->artisan('app:create-demo-accounts')
            ->expectsOutputToContain('Clerk refused: That email address is taken.')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_it_says_so_when_clerk_cannot_be_reached(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->artisan('app:create-demo-accounts')->expectsOutputToContain('Clerk did not answer.')->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
