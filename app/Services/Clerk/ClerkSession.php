<?php

namespace App\Services\Clerk;

/**
 * Whom a valid session token belongs to.
 */
final readonly class ClerkSession
{
    public function __construct(
        public string $userId,
        public ?string $sessionId,
    ) {}
}
