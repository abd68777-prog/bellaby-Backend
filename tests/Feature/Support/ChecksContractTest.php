<?php

namespace Tests\Feature\Support;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

class ChecksContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Replaces a route of the contract by one with this answer.
     *
     * @param  array<string, mixed>  $body
     */
    private function answer(array $body, int $status = 200): void
    {
        Route::middleware('api')->get('/api/v1/users/{user}/deactivation-preview', fn () => response()->json($body, $status));
    }

    private function failureOfTheRequest(): ?string
    {
        try {
            $this->get('/api/v1/users/1/deactivation-preview');
        } catch (AssertionFailedError $error) {
            return $error->getMessage();
        }

        return null;
    }

    public function test_a_response_against_the_contract_fails_the_test_and_names_the_operation(): void
    {
        $this->answer(['data' => ['wrong_name' => 1]]);

        $failure = (string) $this->failureOfTheRequest();

        $this->assertStringStartsWith('GET /users/{}/deactivation-preview answered 200 against the contract.', $failure);
        $this->assertStringContainsString('(balance) are missing', $failure);
        $this->assertStringNotContainsString("\e[", $failure);
    }

    public function test_an_undocumented_status_fails_the_test(): void
    {
        $this->answer(['message' => 'x', 'code' => 'not_found'], 418);

        $this->assertStringContainsString('418', (string) $this->failureOfTheRequest());
    }

    public function test_the_check_can_be_turned_off(): void
    {
        $this->answer(['data' => ['wrong_name' => 1]]);

        $this->assertNull($this->withoutContractCheck()->failureOfTheRequest());
    }

    public function test_the_real_401_matches_and_an_unbuilt_operation_is_skipped(): void
    {
        $this->get('/api/v1/users')->assertUnauthorized();
        $this->actingAs(User::factory()->rep()->create(), 'rep')->get('/api/v1/market-intel/fields')->assertStatus(501);
    }

    public function test_a_route_of_the_tests_own_is_not_compared(): void
    {
        Route::middleware('api')->get('/api/v1/not-in-the-contract', fn () => ['anything' => 1]);

        $this->get('/api/v1/not-in-the-contract')->assertOk();
    }
}
