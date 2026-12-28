<?php

namespace App\Services\Clerk;

use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * The few Clerk Backend API calls that signing in, inviting and the demo
 * accounts need. When Clerk
 * cannot answer, the request fails with a 503: a 401 would sign the user out.
 */
final readonly class ClerkClient
{
    public function __construct(
        #[Config('services.clerk.api_url')] private string $apiUrl,
        #[Config('services.clerk.secret_key')] private ?string $secretKey,
        #[Config('services.clerk.invitation_url')] private ?string $invitationUrl,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->secretKey);
    }

    /**
     * Whether the key belongs to a development instance, where test addresses
     * work and accounts stand for nobody.
     */
    public function isTestInstance(): bool
    {
        return str_starts_with((string) $this->secretKey, 'sk_test_');
    }

    /**
     * Whether someone signed up with this email already.
     */
    public function hasAccount(string $email): bool
    {
        return $this->accountId($email) !== null;
    }

    public function accountId(string $email): ?string
    {
        return $this->get('/users', ['email_address' => $email])[0]['id'] ?? null;
    }

    /**
     * An account that signs in with a password, its email counted as verified.
     */
    public function createAccount(string $email, string $password): void
    {
        $this->send('/users', fn (PendingRequest $http): Response => $http->post('/users', ['email_address' => [$email], 'password' => $password]));
    }

    public function setPassword(string $clerkUserId, string $password): void
    {
        $path = '/users/'.rawurlencode($clerkUserId);

        $this->send($path, fn (PendingRequest $http): Response => $http->patch($path, ['password' => $password]));
    }

    /**
     * @return list<string>
     */
    public function pendingInvitationIds(string $email): array
    {
        // `query` matches parts of an address, so compare the whole of it.
        return collect($this->get('/invitations', ['status' => 'pending', 'query' => $email, 'limit' => 100]))
            ->filter(fn (array $invitation): bool => Str::lower($invitation['email_address']) === Str::lower($email))
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * Emails a link to sign up with. It leads to the frontend's page when one
     * is set, else to Clerk's own.
     */
    public function invite(string $email): void
    {
        $this->post('/invitations', array_filter(['email_address' => $email, 'redirect_url' => $this->invitationUrl]));
    }

    public function revokeInvitation(string $id): void
    {
        $this->post('/invitations/'.rawurlencode($id).'/revoke');
    }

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
     * @param  array<string, string|int>  $query
     * @return array<array-key, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->send($path, fn (PendingRequest $http): Response => $http->get($path, $query ?: null));
    }

    /**
     * @param  array<string, string>  $body
     * @return array<array-key, mixed>
     */
    private function post(string $path, array $body = []): array
    {
        return $this->send($path, fn (PendingRequest $http): Response => $http->post($path, $body));
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     * @return array<array-key, mixed>
     */
    private function send(string $path, Closure $request): array
    {
        try {
            return $request($this->http())->throw()->json();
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
