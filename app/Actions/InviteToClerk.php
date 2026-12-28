<?php

namespace App\Actions;

use App\Enums\ClerkInvitationResult;
use App\Enums\UserType;
use App\Models\User;
use App\Services\Clerk\ClerkClient;

/**
 * Keeps Clerk's pending invitations in step with an account: a web account that
 * has not signed in yet gets one, a closed one none. It reads the account as it
 * is now, so it may run late or twice.
 */
final readonly class InviteToClerk
{
    public function __construct(private ClerkClient $clerk) {}

    /**
     * Sends a new invitation, replacing any that is pending.
     *
     * @param  ?string  $formerEmail  Whose invitation no longer stands.
     */
    public function handle(User $user, ?string $formerEmail = null): ClerkInvitationResult
    {
        if (! $this->clerk->isConfigured()) {
            return ClerkInvitationResult::NotConfigured;
        }

        // A late run must not withdraw what a newer owner of the address got.
        if ($formerEmail !== null && User::query()->where('email', $formerEmail)->doesntExist()) {
            $this->revoke($formerEmail);
        }

        // Linked to Clerk already. A new email unlinks, so it is invited again.
        if ($user->email === null || $user->clerk_user_id !== null) {
            return ClerkInvitationResult::NotNeeded;
        }

        $this->revoke($user->email);

        if ($user->type !== UserType::Web || $user->isDeactivated()) {
            return ClerkInvitationResult::NotNeeded;
        }

        if ($this->clerk->hasAccount($user->email)) {
            return ClerkInvitationResult::HasClerkAccount;
        }

        $this->clerk->invite($user->email);

        return ClerkInvitationResult::Sent;
    }

    private function revoke(string $email): void
    {
        foreach ($this->clerk->pendingInvitationIds($email) as $id) {
            $this->clerk->revokeInvitation($id);
        }
    }
}
