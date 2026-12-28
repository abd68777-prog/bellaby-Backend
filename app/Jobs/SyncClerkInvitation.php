<?php

namespace App\Jobs;

use App\Actions\InviteToClerk;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Invites an account, or withdraws its invitation, after it changed. Queued, so
 * that saving an account never waits for Clerk or fails with it.
 */
class SyncClerkInvitation implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $userId, public ?string $formerEmail = null) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 300, 3600];
    }

    public function handle(InviteToClerk $invite): void
    {
        $user = User::query()->find($this->userId);

        if ($user !== null) {
            $invite->handle($user, $this->formerEmail);
        }
    }
}
