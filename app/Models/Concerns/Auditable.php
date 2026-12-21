<?php

namespace App\Models\Concerns;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * For models whose changes go to the audit log:
 *
 *     $transfer->audited(AuditAction::TransferCancel, fn () => $transfer->update([...]));
 *
 * A new record is logged after it is created, in the same transaction:
 *
 *     $transfer->recordAudit(AuditAction::TransferCreate, after: $transfer->auditSnapshot());
 */
trait Auditable
{
    /**
     * The record as the contract names its fields. Leave out what holders of
     * `audit.view` may not see elsewhere, such as a salary.
     *
     * @return array<string, mixed>
     */
    abstract public function auditSnapshot(): array;

    /**
     * Runs a change and logs what it changed. Both are saved or neither is.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @param  ?User  $onBehalfOf  Whose delegation the user acts by.
     * @return TResult
     */
    public function audited(AuditAction $action, Closure $change, ?User $onBehalfOf = null): mixed
    {
        return DB::transaction(function () use ($action, $change, $onBehalfOf): mixed {
            $before = $this->plainAuditSnapshot();
            $result = $change();
            $after = $this->exists ? $this->refresh()->plainAuditSnapshot() : [];

            $this->recordAudit(
                $action,
                array_filter($before, fn (mixed $value, string $field): bool => ! $this->exists || $value !== ($after[$field] ?? null), ARRAY_FILTER_USE_BOTH),
                array_filter($after, fn (mixed $value, string $field): bool => $value !== ($before[$field] ?? null), ARRAY_FILTER_USE_BOTH),
                $onBehalfOf,
            );

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function recordAudit(AuditAction $action, array $before = [], array $after = [], ?User $onBehalfOf = null): AuditLog
    {
        // Without a signed-in user it is a scheduled job, which has no address.
        $userId = Auth::hasUser() ? Auth::id() : null;

        return AuditLog::query()->create([
            'user_id' => $userId,
            'on_behalf_of_id' => $onBehalfOf?->id,
            'action' => $action,
            'entity_type' => $action->entity(),
            'entity_id' => $this->getKey(),
            'before' => $before ?: null,
            'after' => $after ?: null,
            'ip' => $userId === null ? null : request()->ip(),
        ]);
    }

    /**
     * Enums and dates as they are stored, so that two snapshots compare.
     *
     * @return array<string, mixed>
     */
    private function plainAuditSnapshot(): array
    {
        return json_decode(json_encode($this->auditSnapshot(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }
}
