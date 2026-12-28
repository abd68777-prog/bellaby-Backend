<?php

namespace App\Auth;

use App\Actions\RecordSecurityEvent;
use App\Enums\BlockType;
use App\Enums\ErrorCode;
use App\Enums\SecurityEventKind;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\Block;
use App\Models\User;
use App\Services\Clerk\ClerkClient;
use App\Services\Clerk\ClerkTokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The `clerk` guard: finds the web user behind a Clerk session token. Nobody
 * signs up by themselves; IT adds the email first, and the Clerk account is
 * matched to it on the first request.
 */
final readonly class AuthenticateClerkUser
{
    private const int EMAIL_LIFETIME_SECONDS = 600;

    /**
     * How long a session is remembered as one that signed in already.
     */
    private const int SESSION_LIFETIME_DAYS = 30;

    public function __construct(
        private ClerkTokenVerifier $tokens,
        private ClerkClient $clerk,
        private RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @throws ApiException When the token is valid but its owner may not enter.
     */
    public function __invoke(Request $request): ?User
    {
        $session = $this->tokens->sessionFrom((string) $request->bearerToken());

        if ($session === null) {
            return null;
        }

        $clerkUserId = $session->userId;

        $user = User::query()->firstWhere('clerk_user_id', $clerkUserId);
        $email = $user !== null ? $user->email : $this->emailOf($clerkUserId);

        if (Block::isActiveFor(BlockType::Email, $email)) {
            $this->recordSecurityEvent->handle(SecurityEventKind::BlockedAttempt, email: $email);

            throw new ApiException(ErrorCode::EmailBlocked);
        }

        $user ??= $this->matchByEmail($clerkUserId, $email);

        if ($user === null) {
            $this->recordSecurityEvent->handle(SecurityEventKind::UnknownEmail, email: $email);

            throw new ApiException(ErrorCode::AccountNotProvisioned);
        }

        if ($user->isDeactivated()) {
            throw new ApiException(ErrorCode::AccountDisabled);
        }

        $this->rememberSignIn($user, $session->sessionId);

        return $user;
    }

    /**
     * Clerk signs users in without us: the first request of a session tells.
     */
    private function rememberSignIn(User $user, ?string $sessionId): void
    {
        if ($sessionId !== null && Cache::add('clerk:session:'.$sessionId, true, now()->addDays(self::SESSION_LIFETIME_DAYS))) {
            $user->forceFill(['last_login_at' => now()])->save();
        }
    }

    private function matchByEmail(string $clerkUserId, ?string $email): ?User
    {
        if ($email === null) {
            return null;
        }

        $user = User::query()->where('type', UserType::Web)->firstWhere('email', $email);

        // The database ignores accents when it compares; an identity must not.
        if ($user?->email !== $email) {
            return null;
        }

        $user->forceFill(['clerk_user_id' => $clerkUserId])->save();

        return $user;
    }

    private function emailOf(string $clerkUserId): ?string
    {
        return Cache::remember(
            'clerk:email:'.$clerkUserId,
            self::EMAIL_LIFETIME_SECONDS,
            fn (): ?string => $this->clerk->verifiedEmail($clerkUserId),
        );
    }
}
