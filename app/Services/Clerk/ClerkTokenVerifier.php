<?php

namespace App\Services\Clerk;

use Clerk\Backend\Helpers\Jwks\TokenTypes;
use Clerk\Backend\Helpers\Jwks\TokenVerificationException;
use Clerk\Backend\Helpers\Jwks\VerifyToken;
use Clerk\Backend\Helpers\Jwks\VerifyTokenOptions;
use Firebase\JWT\JWK;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Cache;

/**
 * Checks Clerk session tokens against the instance's signing keys. The SDK
 * keeps fetched keys for one PHP process only, so they are cached here.
 */
final readonly class ClerkTokenVerifier
{
    private const string KEYS_CACHE = 'clerk:signing-keys';

    private const int KEYS_LIFETIME_SECONDS = 3600;

    /**
     * An unknown key id may be a new key or a forged token, so it triggers a
     * new fetch at most this often.
     */
    private const int REFRESH_COOLDOWN_SECONDS = 60;

    /**
     * @param  list<string>  $authorizedParties
     */
    public function __construct(
        private ClerkClient $clerk,
        #[Config('services.clerk.jwt_key')] private string $jwtKey,
        #[Config('services.clerk.authorized_parties')] private array $authorizedParties,
    ) {}

    /**
     * The session behind a token, or null when the token is not valid.
     */
    public function sessionFrom(string $token): ?ClerkSession
    {
        $header = $this->headerOf($token);

        if (($header['cat'] ?? null) !== TokenTypes::SESSION_TOKEN_CATEGORY || ! is_string($header['kid'] ?? null)) {
            return null;
        }

        $publicKey = $this->jwtKey !== '' ? $this->jwtKey : $this->publicKey($header['kid']);

        if ($publicKey === null) {
            return null;
        }

        try {
            $claims = VerifyToken::verifyToken($token, new VerifyTokenOptions(
                jwtKey: $publicKey,
                authorizedParties: $this->authorizedParties,
            ));
        } catch (TokenVerificationException) {
            return null;
        }

        // A pending session still has steps to finish in Clerk.
        return ($claims->sts ?? null) === 'pending' ? null : new ClerkSession($claims->sub, $claims->sid ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function headerOf(string $token): array
    {
        $segments = explode('.', $token);

        if (count($segments) !== 3) {
            return [];
        }

        $header = json_decode((string) base64_decode(strtr($segments[0], '-_', '+/'), true), true);

        return is_array($header) ? $header : [];
    }

    private function publicKey(string $keyId): ?string
    {
        $keys = Cache::get(self::KEYS_CACHE);

        if (isset($keys[$keyId])) {
            return $keys[$keyId];
        }

        if ($keys !== null && ! Cache::add(self::KEYS_CACHE.':refreshed', true, self::REFRESH_COOLDOWN_SECONDS)) {
            return null;
        }

        $keys = $this->fetchKeys();
        Cache::put(self::KEYS_CACHE, $keys, self::KEYS_LIFETIME_SECONDS);

        return $keys[$keyId] ?? null;
    }

    /**
     * @return array<string, string> PEM public keys by key id.
     */
    private function fetchKeys(): array
    {
        $keys = [];

        foreach (JWK::parseKeySet(['keys' => $this->clerk->signingKeys()], 'RS256') as $keyId => $key) {
            $keys[(string) $keyId] = openssl_pkey_get_details($key->getKeyMaterial())['key'];
        }

        return $keys;
    }
}
