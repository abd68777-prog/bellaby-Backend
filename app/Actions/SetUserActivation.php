<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Closes an account at once, or opens it again. Repeating either changes
 * nothing.
 */
final readonly class SetUserActivation
{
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
            }

            return $user;
        });
    }

    private function lock(User $user): User
    {
        return User::query()->lockForUpdate()->findOrFail($user->id);
    }
}
