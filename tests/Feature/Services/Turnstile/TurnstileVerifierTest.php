<?php

namespace Tests\Feature\Services\Turnstile;

use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TurnstileVerifierTest extends TestCase
{
    private MockInterface $log;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.turnstile.secret_key' => 'test-secret']);
        $this->log = Log::spy();
    }

    public function test_it_sends_the_token_and_nothing_about_the_visitor(): void
    {
        Http::fake(['challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true, 'error-codes' => []])]);

        $this->assertTrue($this->accepts());

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->data() === ['secret' => 'test-secret', 'response' => 'token']);
        $this->log->shouldNotHaveReceived('error');
    }

    #[DataProvider('refusals')]
    public function test_it_refuses_a_wrong_token(string $error): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'error-codes' => [$error]])]);

        $this->assertFalse($this->accepts());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusals(): array
    {
        return ['invalid' => ['invalid-input-response'], 'expired or used' => ['timeout-or-duplicate'], 'malformed' => ['bad-request']];
    }

    /**
     * @param  array<string, mixed>|string  $body
     */
    #[DataProvider('failures')]
    public function test_it_lets_the_visitor_through_when_it_cannot_check(array|string $body, int $status): void
    {
        Http::fake(['*' => Http::response($body, $status)]);

        $this->assertTrue($this->accepts());
        $this->assertFailureLogged();
    }

    /**
     * @return array<string, array{array<string, mixed>|string, int}>
     */
    public static function failures(): array
    {
        return [
            'an error of Cloudflare' => [['success' => false, 'error-codes' => ['internal-error']], 200],
            'a wrong key' => [['success' => false, 'error-codes' => ['invalid-input-secret']], 400],
            'a page in place of an answer' => ['<html>Bad gateway</html>', 502],
        ];
    }

    public function test_it_lets_the_visitor_through_when_cloudflare_does_not_answer(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->assertTrue($this->accepts());
        $this->assertFailureLogged();
    }

    public function test_it_lets_the_visitor_through_without_a_key(): void
    {
        config(['services.turnstile.secret_key' => '']);
        Http::fake();

        $this->assertTrue($this->accepts());
        Http::assertNothingSent();
        $this->assertFailureLogged();
    }

    private function accepts(): bool
    {
        return app(TurnstileVerifier::class)->accepts('token');
    }

    /**
     * With neither the key nor the token.
     */
    private function assertFailureLogged(): void
    {
        $this->log->shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => ! str_contains((string) json_encode($context), 'test-secret') && ! str_contains((string) json_encode($context), '"token"'),
        );
    }
}
