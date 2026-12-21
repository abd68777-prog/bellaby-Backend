<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EnsureIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = '0b9f2f0e-5a55-4a53-9d5e-0f3f5f0f7a11';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'idempotent'])->post('/api/v1/idempotency-test', function (Request $request) {
            $request->validate(['name' => ['required']]);
            $user = User::factory()->create(['name' => $request->string('name')]);

            return response()->json(['data' => ['id' => $user->id]], 201);
        });
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<Response>
     */
    private function send(User $user, array $body, ?string $key = self::KEY): TestResponse
    {
        return $this->actingAs($user)
            ->postJson('/api/v1/idempotency-test', $body, $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    public function test_a_retry_replays_the_first_response_without_creating_again(): void
    {
        $user = User::factory()->create();

        $first = $this->send($user, ['name' => 'Amal'])->assertCreated();
        $retry = $this->send($user, ['name' => 'Amal'])->assertCreated()->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->content(), $retry->content());
        $this->assertSame(1, User::query()->where('name', 'Amal')->count());
    }

    public function test_the_same_key_with_another_body_receives_a_422(): void
    {
        $user = User::factory()->create();
        $this->send($user, ['name' => 'Amal']);

        $this->send($user, ['name' => 'Omar'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'idempotency_key_reused')
            ->assertJsonStructure(['message', 'code', 'errors' => ['Idempotency-Key']]);

        $this->assertDatabaseMissing('users', ['name' => 'Omar']);
    }

    public function test_the_key_is_free_again_after_24_hours(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $this->send($user, ['name' => 'Amal']);

        $this->travel(24)->hours();

        $this->send($user, ['name' => 'Omar'])->assertCreated()->assertHeaderMissing('Idempotency-Replayed');
    }

    public function test_two_users_can_use_the_same_key(): void
    {
        $this->send(User::factory()->create(), ['name' => 'Amal'])->assertCreated();
        $this->send(User::factory()->create(), ['name' => 'Amal'])->assertCreated();

        $this->assertSame(2, User::query()->where('name', 'Amal')->count());
    }

    public function test_a_rejected_attempt_can_be_corrected_with_the_same_key(): void
    {
        $user = User::factory()->create();

        $this->send($user, [])->assertUnprocessable();
        $this->send($user, ['name' => 'Amal'])->assertCreated();
    }

    public function test_requests_without_a_key_are_never_deduplicated(): void
    {
        $user = User::factory()->create();

        $this->send($user, ['name' => 'Amal'], null)->assertCreated();
        $this->send($user, ['name' => 'Amal'], null)->assertCreated();

        $this->assertSame(2, User::query()->where('name', 'Amal')->count());
    }

    public function test_a_key_that_is_not_a_uuid_receives_a_422(): void
    {
        $this->send(User::factory()->create(), ['name' => 'Amal'], 'abc')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.Idempotency-Key', ['يجب أن يكون Idempotency-Key معرّف UUID صحيحًا.']);
    }

    public function test_a_retry_that_outwaits_the_running_attempt_receives_a_429(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $user = User::factory()->create();
        Cache::lock("idempotency:{$user->id}:".self::KEY, 60)->get();

        $this->send($user, ['name' => 'Amal'])->assertTooManyRequests()->assertHeader('Retry-After', '10');

        $this->assertDatabaseMissing('users', ['name' => 'Amal']);
    }

    public function test_pruning_removes_only_expired_keys(): void
    {
        $this->freezeSecond();
        $this->send(User::factory()->create(), ['name' => 'Amal']);

        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]]);
        $this->assertDatabaseCount('idempotency_keys', 1);

        $this->travel(24)->hours();
        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]]);
        $this->assertDatabaseEmpty('idempotency_keys');
    }
}
