<?php

namespace App\Services\Turnstile;

use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks Cloudflare Turnstile whether a person filled in the form.
 */
final readonly class TurnstileVerifier
{
    /** What is wrong on our side or on Cloudflare's, not in the visitor's token. */
    private const array FAILURES = ['missing-input-secret', 'invalid-input-secret', 'internal-error'];

    public function __construct(
        #[Config('services.turnstile.url')] private string $url,
        #[Config('services.turnstile.secret_key')] private ?string $secretKey,
    ) {}

    /**
     * False only when Turnstile refuses the token. When it cannot be asked the
     * visitor is let through, so that no message is lost.
     */
    public function accepts(string $token): bool
    {
        if (blank($this->secretKey)) {
            return $this->letThrough('TURNSTILE_SECRET_KEY is not set.');
        }

        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(5)
                ->post($this->url, ['secret' => $this->secretKey, 'response' => $token]);
        } catch (ConnectionException $exception) {
            return $this->letThrough($exception->getMessage());
        }

        $isAccepted = $response->json('success');
        $errors = (array) $response->json('error-codes', []);

        if (! is_bool($isAccepted) || array_intersect($errors, self::FAILURES) !== []) {
            return $this->letThrough("HTTP {$response->status()}", $errors);
        }

        return $isAccepted;
    }

    /**
     * @param  array<array-key, mixed>  $errors
     */
    private function letThrough(string $reason, array $errors = []): true
    {
        Log::error('Turnstile could not check a visitor, who was let through.', ['reason' => $reason, 'errors' => $errors]);

        return true;
    }
}
