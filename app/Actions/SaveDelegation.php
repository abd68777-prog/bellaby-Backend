<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Grants a delegation, and ends it early.
 */
final readonly class SaveDelegation
{
    /**
     * A person gives to one at a time, and acts for one at a time.
     *
     * @throws ApiException When either already has a delegation in the period.
     */
    public function create(User $delegator, int $delegateId, string $from, string $to): Delegation
    {
        return DB::transaction(function () use ($delegator, $delegateId, $from, $to): Delegation {
            // In one order, so that two grants never wait for each other.
            User::query()->whereKey([$delegator->id, $delegateId])->orderBy('id')->lockForUpdate()->get();

            $overlaps = Delegation::query()
                ->whereNull('ended_at')
                ->where('starts_on', '<=', $to)
                ->where('ends_on', '>=', $from)
                ->where(fn (Builder $query) => $query->where('delegator_id', $delegator->id)->orWhere('delegate_id', $delegateId))
                ->exists();

            if ($overlaps) {
                throw new ApiException(ErrorCode::DelegationOverlap);
            }

            $delegation = Delegation::query()->create([
                'delegator_id' => $delegator->id,
                'delegate_id' => $delegateId,
                'starts_on' => $from,
                'ends_on' => $to,
            ]);
            $delegation->recordAudit(AuditAction::DelegationCreate, after: $delegation->auditSnapshot());

            return $delegation;
        });
    }

    /**
     * Ends it now, or cancels one that has not begun. One that is over stays
     * as it is: the contract names no conflict for it.
     */
    public function end(Delegation $delegation): Delegation
    {
        return DB::transaction(function () use ($delegation): Delegation {
            $delegation = Delegation::query()->lockForUpdate()->findOrFail($delegation->id);

            if (Delegation::query()->open()->whereKey($delegation->id)->exists()) {
                $delegation->audited(AuditAction::DelegationEnd, fn () => $delegation->forceFill(['ended_at' => now()])->save());
            }

            return $delegation;
        });
    }
}
