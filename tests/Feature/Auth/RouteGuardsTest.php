<?php

namespace Tests\Feature\Auth;

use App\Enums\BlockType;
use App\Models\Block;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\ClerkInstance;
use Tests\TestCase;

class RouteGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_route_for_both_schemes_accepts_either_token(): void
    {
        Route::middleware(['api', 'auth:clerk,rep'])
            ->get('/api/v1/guard-test', fn (Request $request) => ['id' => $request->user()->id]);

        $clerk = new ClerkInstance;
        $clerk->addUser('user_1', 'amal@example.com');
        $webUser = User::factory()->create(['email' => 'amal@example.com']);
        $device = Device::factory()->create();

        $this->withToken($clerk->token('user_1'))->get('/api/v1/guard-test')->assertExactJson(['id' => $webUser->id]);

        Auth::forgetGuards();
        $this->withToken($device->issueToken()->plainTextToken)->get('/api/v1/guard-test')->assertExactJson(['id' => $device->user_id]);
    }

    public function test_each_scheme_is_refused_on_the_others_routes(): void
    {
        Route::middleware(['api', 'auth:clerk'])->get('/api/v1/web-only', fn () => 'ok');
        Route::middleware(['api', 'auth:rep'])->get('/api/v1/rep-only', fn () => 'ok');

        $clerk = new ClerkInstance;
        $clerk->addUser('user_1', 'amal@example.com');
        User::factory()->create(['email' => 'amal@example.com']);

        $this->withToken($clerk->token('user_1'))->get('/api/v1/rep-only')->assertUnauthorized();
        $this->withToken(Device::factory()->create()->issueToken()->plainTextToken)->get('/api/v1/web-only')->assertUnauthorized();
    }

    public function test_a_public_route_ignores_the_token_of_a_blocked_user(): void
    {
        Route::middleware('api')->get('/api/v1/public-test', fn () => 'ok');

        $clerk = new ClerkInstance;
        $clerk->addUser('user_1', 'amal@example.com');
        Block::factory()->create(['type' => BlockType::Email, 'value' => 'amal@example.com']);

        $this->withToken($clerk->token('user_1'))->get('/api/v1/public-test')->assertOk();
    }

    public function test_signed_in_users_behind_one_address_have_separate_rate_limits(): void
    {
        config(['app.api_rate_limit' => 1]);
        Route::middleware(['api', 'auth:rep'])->get('/api/v1/rep-only', fn () => 'ok');
        $first = Device::factory()->create()->issueToken()->plainTextToken;
        $second = Device::factory()->create()->issueToken()->plainTextToken;

        $this->withToken($first)->get('/api/v1/rep-only')->assertOk();
        Auth::forgetGuards();
        $this->withToken($second)->get('/api/v1/rep-only')->assertOk();
        Auth::forgetGuards();
        $this->withToken($first)->get('/api/v1/rep-only')->assertTooManyRequests();
    }
}
