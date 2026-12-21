<?php

namespace Tests\Fixtures;

use Clerk\Backend\Helpers\Jwks\TokenTypes;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use phpseclib3\Crypt\RSA;
use phpseclib3\Crypt\RSA\PrivateKey;

/**
 * Stands in for Clerk: signs session tokens and answers its Backend API.
 */
final class ClerkInstance
{
    /** @var array<string, PrivateKey> Generating a key is slow, so tests share them. */
    private static array $keys = [];

    public string $keyId = 'ins_first';

    /** @var array<string, array{email: string, status: string}> */
    private array $users = [];

    public int $jwksRequests = 0;

    public bool $isDown = false;

    public function __construct()
    {
        config([
            'services.clerk.secret_key' => 'test-secret',
            'services.clerk.jwt_key' => '',
            'services.clerk.authorized_parties' => ['https://app.example.com'],
        ]);

        Http::preventStrayRequests();
        Http::fake(['api.clerk.com/*' => fn (Request $request) => $this->respond($request)]);
    }

    public function addUser(string $clerkUserId, string $email, string $status = 'verified'): void
    {
        $this->users[$clerkUserId] = ['email' => $email, 'status' => $status];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function token(string $clerkUserId, array $claims = [], ?string $signedBy = null, string $category = TokenTypes::SESSION_TOKEN_CATEGORY): string
    {
        return JWT::encode(
            ['sub' => $clerkUserId, 'azp' => 'https://app.example.com', 'iat' => time(), 'exp' => time() + 60, ...$claims],
            (string) self::key($signedBy ?? $this->keyId),
            'RS256',
            $this->keyId,
            ['cat' => $category],
        );
    }

    private function respond(Request $request): mixed
    {
        if ($this->isDown) {
            return Http::response(status: 500);
        }

        if (str_ends_with($request->url(), '/jwks')) {
            $this->jwksRequests++;
            $jwk = json_decode(self::key($this->keyId)->getPublicKey()->toString('JWK'), true)['keys'][0];

            return Http::response(['keys' => [[...$jwk, 'kid' => $this->keyId, 'alg' => 'RS256', 'use' => 'sig']]]);
        }

        $user = $this->users[basename($request->url())];

        return Http::response([
            'primary_email_address_id' => 'idn_primary',
            'email_addresses' => [
                ['id' => 'idn_other', 'email_address' => 'other@example.com', 'verification' => ['status' => 'verified']],
                ['id' => 'idn_primary', 'email_address' => $user['email'], 'verification' => ['status' => $user['status']]],
            ],
        ]);
    }

    private static function key(string $name): PrivateKey
    {
        return self::$keys[$name] ??= RSA::createKey(2048);
    }
}
