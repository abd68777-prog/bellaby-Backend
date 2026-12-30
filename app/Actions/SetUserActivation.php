<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\UserType;
use App\Jobs\SyncClerkInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Closes an account at once, or opens it again. Repeating either changes
 * nothing.
 */
final readonly class SetUserActivation
{
    public function __construct(private HandOverTasks $tasks) {}

    public function deactivate(User $user, string $reason): User
    {
        return DB::transaction(function () use ($user, $reason): User {
            $user = $this->lock($user);

            if ($user->isDeactivated()) {
                return $user;
            }

            $user->audited(AuditAction::UserDeactivate, fn () => $user
                ->forceFill(['deactivated_at' => now(), 'deactivation_reason' => $reason])
                ->save());

            // A web session needs no ending: the guard refuses the account.
            $user->boundDevice()?->revoke('تعطيل الحساب');
            $this->tasks->handle($user);
            $this->syncInvitation($user);

            return $user;
        });
    }

    /**
     * The phone is not bound again: the next sign-in binds one.
     */
    public function activate(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $user = $this->lock($user);

            if ($user->isDeactivated()) {
                $user->audited(AuditAction::UserActivate, fn () => $user
                    ->forceFill(['deactivated_at' => null, 'deactivation_reason' => null])
                    ->save());
                $this->syncInvitation($user);
            }

            return $user;
        });
    }

    /**
     * A closed account loses its pending invitation, a reopened one gets a new one.
     */
    private function syncInvitation(User $user): void
    {
        if ($user->type === UserType::Web && $user->clerk_user_id === null) {
            SyncClerkInvitation::dispatch($user->id)->afterCommit();
        }
    }

    private function lock(User $user): User
    {
        return User::query()->lockForUpdate()->findOrFail($user->id);
    }
}
