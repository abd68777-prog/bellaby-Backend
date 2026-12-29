<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Jobs\SyncClerkInvitation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates an account or changes one. Nobody signs up by themselves.
 */
final readonly class SaveUser
{
    /**
     * @param  array<string, mixed>  $input  Fields of the contract's `UserInput`; the ones left out stay as they are.
     *
     * @throws ApiException When the email or the phone belongs to another account.
     */
    public function handle(User $user, array $input): User
    {
        $this->ensureIsFree($user, $input);

        try {
            return $user->exists ? $this->update($user, $input) : $this->create($user, $input);
        } catch (UniqueConstraintViolationException $exception) {
            // Taken since the check.
            $this->ensureIsFree($user, $input);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function create(User $user, array $input): User
    {
        return DB::transaction(function () use ($user, $input): User {
            $this->save($user, $input);
            $user->recordAudit(AuditAction::UserCreate, after: $user->auditSnapshot());

            if ($user->type === UserType::Web) {
                SyncClerkInvitation::dispatch($user->id)->afterCommit();
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function update(User $user, array $input): User
    {
        return $user->audited(AuditAction::UserUpdate, function () use ($user, $input): User {
            $formerEmail = $user->email;
            $this->save($user, $input);

            if ($user->wasChanged(['email', 'type'])) {
                SyncClerkInvitation::dispatch($user->id, $formerEmail)->afterCommit();
            }

            // Only the app has a phone to bind.
            if ($user->type !== UserType::Rep) {
                $user->boundDevice()?->revoke('تغيّر نوع الحساب');
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function save(User $user, array $input): void
    {
        $user->fill(Arr::except($input, ['role_id', 'governorate_ids']))->save();

        if (isset($input['role_id'])) {
            $user->syncRoles(Role::query()->findOrFail($input['role_id']));
        }

        if (isset($input['governorate_ids'])) {
            $changes = $user->governorates()->sync($input['governorate_ids']);

            // Past the model: saving it again would forget what this save changed.
            if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                User::query()->whereKey($user->id)->update(['scope_changed_at' => now()]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function ensureIsFree(User $user, array $input): void
    {
        foreach (['email' => ErrorCode::EmailTaken, 'phone' => ErrorCode::PhoneTaken] as $field => $errorCode) {
            $isTaken = isset($input[$field])
                && User::query()->where($field, $input[$field])->whereKeyNot($user->id)->exists();

            if ($isTaken) {
                throw ApiException::forField($errorCode, $field);
            }
        }
    }
}
