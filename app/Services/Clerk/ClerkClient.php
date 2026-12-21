<?php

namespace App\Services\Clerk;

use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * The few Clerk Backend API calls that signing in needs. When Clerk cannot
 * answer, the request fails with a 503: a 401 would sign the user out.
 */
final readonly class ClerkClient
{
    public function __construct(
        #[Config('services.clerk.api_url')] private string $apiUrl,
        #[Config('services.clerk.secret_key')] private ?string $secretKey,
    ) {}

    /**
     * The public signing keys, as JSON Web Keys.
     *
     * @return list<array<string, mixed>>
     */
    public function signingKeys(): array
    {
        return $this->get('/jwks')['keys'] ?? [];
    }

    /**
     * The user's primary email, or null when it is missing or not verified.
     */
    public function verifiedEmail(string $clerkUserId): ?string
    {
        $user = $this->get('/users/'.rawurlencode($clerkUserId));

        foreach ($user['email_addresses'] ?? [] as $email) {
            if ($email['id'] === $user['primary_email_address_id'] && ($email['verification']['status'] ?? null) === 'verified') {
                return Str::lower($email['email_address']);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        try {
            return $this->http()->get($path)->throw()->json();
        } catch (ConnectionException|RequestException $exception) {
            // report() asks the guard for the current user, which leads back here.
            Log::error('Clerk did not answer.', ['path' => $path, 'exception' => $exception]);

            throw new ServiceUnavailableHttpException(previous: $exception);
        }
    }

    private function http(): PendingRequest
    {
        if (blank($this->secretKey)) {
            throw new RuntimeException('Clerk is not configured: set CLERK_SECRET_KEY.');
        }

        return Http::baseUrl($this->apiUrl)
            ->withToken($this->secretKey)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(5);
    }
}
