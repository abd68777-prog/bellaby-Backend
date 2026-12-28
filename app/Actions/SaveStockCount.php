<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DiscrepancySource;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Batch;
use App\Models\Delegation;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockCountReturn;
use App\Models\StockDiscrepancy;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\Stock\Balances;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Runs a count of a warehouse from its creation to the decision on it.
 */
final readonly class SaveStockCount
{
    private const string APPROVE = 'stock_counts.approve';

    public function __construct(private StockLedger $ledger) {}

    /**
     * @param  array{location_id: int|string, assigned_to?: int|string|null, note?: ?string}  $data  Validated.
     *
     * @throws ApiException When the place has an open count already.
     */
    public function create(User $user, array $data): StockCount
    {
        return DB::transaction(function () use ($user, $data): StockCount {
            // Locked, so that two counts of the place cannot both pass the check.
            $location = Location::query()->lockForUpdate()->findOrFail((int) $data['location_id']);

            if (StockCount::query()->where('location_id', $location->id)->whereIn('status', [StockCountStatus::InProgress, StockCountStatus::Submitted])->exists()) {
                throw new ApiException(ErrorCode::CountInProgress);
            }

            $count = StockCount::query()->create([
                'location_id' => $location->id,
                'status' => StockCountStatus::InProgress,
                'assigned_to' => $data['assigned_to'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $user->id,
                'created_at' => now(),
            ]);

            $count->recordAudit(AuditAction::StockCountCreate, after: $count->auditSnapshot());
            $this->tell($count->assignee, NotificationType::StockCountAssigned, $count);

            return $count;
        });
    }

    /**
     * Notes what is on the shelf against what the books say at that moment.
     * A batch counted again replaces its line.
     *
     * @throws ApiException When the count was sent already.
     */
    public function saveLine(User $user, StockCount $count, Batch $batch, int $actual): StockCountLine
    {
        return DB::transaction(function () use ($user, $count, $batch, $actual): StockCountLine {
            $count = $this->lock($count);

            if ($count->status !== StockCountStatus::InProgress) {
                throw new ApiException(ErrorCode::LinesLocked);
            }

            // Locked before the moment is taken, so no movement slips between.
            $balance = StockBalance::query()->where(['location_id' => $count->location_id, 'batch_id' => $batch->id])->lockForUpdate()->first();

            $line = $count->lines()->where(['batch_id' => $batch->id, 'superseded' => false])->first() ?? $count->lines()->make(['batch_id' => $batch->id]);
            $line->fill([
                'actual_qty' => $actual,
                // Held units left the shelf, or are set aside from it.
                'expected_qty' => $balance === null ? 0 : $balance->on_hand - $balance->held,
                'counted_at' => now(),
                'counted_by' => $user->id,
                'last_movement_id' => (int) StockMovement::query()->max('id'),
            ])->save();

            return $line;
        });
    }

    /**
     * @throws ApiException When it was sent already, or nothing was counted.
     */
    public function submit(User $user, StockCount $count): StockCount
    {
        return DB::transaction(function () use ($user, $count): StockCount {
            $count = $this->lock($count);

            if ($count->status !== StockCountStatus::InProgress) {
                throw new ApiException(ErrorCode::InvalidStatus);
            }

            if ($count->lines()->where('superseded', false)->doesntExist()) {
                throw new ApiException(ErrorCode::CountHasNoLines);
            }

            $count->audited(AuditAction::StockCountSubmit, fn () => $count->update([
                'status' => StockCountStatus::Submitted,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
            ]));

            Notification::send($this->approvers($count), $this->notification(NotificationType::StockCountSubmitted, $count));

            return $count;
        });
    }

    /**
     * Puts the differences into the books and hands each to monitoring.
     *
     * @throws ApiException When it was decided already, the user may not decide
     *                      on it, or a shortage exceeds what is left.
     */
    public function approve(User $user, StockCount $count): StockCount
    {
        return DB::transaction(function () use ($user, $count): StockCount {
            $count = $this->lockToDecide($user, $count);
            $onBehalfOf = $user->actingOnBehalfOf(self::APPROVE);

            $count->audited(AuditAction::StockCountApprove, function () use ($user, $count, $onBehalfOf): void {
                // In batch order, like every other writer of several balances.
                $lines = $count->lines()->where('superseded', false)->with('batch.item')->get()->sortBy('batch_id');

                // All of them before any adjustment moves the books.
                $lines->each(fn (StockCountLine $line) => $this->recalculate($count, $line));
                $differing = $lines->filter(fn (StockCountLine $line): bool => $line->difference() !== 0);
                $differing->each(fn (StockCountLine $line) => $this->adjust($user, $count, $line));

                $count->update([
                    'status' => StockCountStatus::Approved,
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                    'on_behalf_of_id' => $onBehalfOf?->id,
                    'adjustments_count' => $differing->count(),
                ]);
            }, $onBehalfOf);

            return $count;
        });
    }

    /**
     * Sends it back to be counted again. The lines stay, superseded.
     *
     * @throws ApiException When it was decided already, or the user may not decide on it.
     */
    public function sendBack(User $user, StockCount $count, string $reason): StockCount
    {
        return DB::transaction(function () use ($user, $count, $reason): StockCount {
            $count = $this->lockToDecide($user, $count);
            $onBehalfOf = $user->actingOnBehalfOf(self::APPROVE);

            $count->audited(AuditAction::StockCountReturn, function () use ($user, $count, $reason, $onBehalfOf): void {
                $count->lines()->where('superseded', false)->update(['superseded' => true]);
                $count->returns()->create([
                    'reason' => $reason,
                    'returned_by' => $user->id,
                    'on_behalf_of_id' => $onBehalfOf?->id,
                    'returned_at' => now(),
                ]);
                $count->update(['status' => StockCountStatus::InProgress, 'submitted_at' => null]);
            }, $onBehalfOf);

            $this->tell($count->assignee ?? $count->submitter, NotificationType::StockCountReturned, $count);

            return $count;
        });
    }

    /**
     * @throws ApiException When it was approved or cancelled.
     */
    public function cancel(User $user, StockCount $count, string $reason): StockCount
    {
        return DB::transaction(function () use ($user, $count, $reason): StockCount {
            $count = $this->lock($count);

            if (! in_array($count->status, [StockCountStatus::InProgress, StockCountStatus::Submitted], true)) {
                throw new ApiException(ErrorCode::InvalidStatus);
            }

            $count->audited(AuditAction::StockCountCancel, fn () => $count->update([
                'status' => StockCountStatus::Cancelled,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]));

            return $count;
        });
    }

    private function lock(StockCount $count): StockCount
    {
        return StockCount::query()->lockForUpdate()->findOrFail($count->id);
    }

    /**
     * The count, when it waits for a decision that the user may make.
     */
    private function lockToDecide(User $user, StockCount $count): StockCount
    {
        $count = $this->lock($count);
        $user->ensureMayDecide(self::APPROVE, $count->created_by, $count->assigned_to);

        if ($count->status === StockCountStatus::Submitted) {
            return $count;
        }

        /** @var ?StockCountReturn $returned */
        $returned = $count->status === StockCountStatus::InProgress ? $count->returns()->reorder('id', 'desc')->first() : null;

        if ($count->status === StockCountStatus::Approved) {
            $this->refuseAsDecided($count, $count->approver, $count->approved_at, null, $count->onBehalfOf);
        }

        if ($returned !== null) {
            $this->refuseAsDecided($count, $returned->returner, $returned->returned_at, $returned->reason, $returned->onBehalfOf);
        }

        throw new ApiException(ErrorCode::InvalidStatus, details: [
            'current_status' => $count->status,
            'changed_by' => $count->canceller === null ? null : new UserRefResource($count->canceller),
            'changed_at' => $count->cancelled_at,
        ]);
    }

    private function refuseAsDecided(StockCount $count, ?User $by, mixed $at, ?string $reason, ?User $onBehalfOf): never
    {
        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $count->status,
            'decided_by' => $by === null ? null : new UserRefResource($by),
            'decided_at' => $at,
            'reason' => $reason,
            'on_behalf_of' => $onBehalfOf === null ? null : new UserRefResource($onBehalfOf),
        ]);
    }

    /**
     * A movement that reached the server after the line was counted, and is
     * dated before it, changes what should have been on the shelf.
     */
    private function recalculate(StockCount $count, StockCountLine $line): void
    {
        $isLate = StockMovement::query()
            ->where('id', '>', $line->last_movement_id)
            ->where('batch_id', $line->batch_id)
            ->where('occurred_at', '<', $line->counted_at)
            ->where(fn (Builder $either) => $either->where('from_location_id', $count->location_id)->orWhere('to_location_id', $count->location_id))
            ->exists();

        if (! $isLate) {
            return;
        }

        $expected = (int) DB::query()
            ->fromSub(Balances::query($line->counted_at), 's')
            ->where(['location_id' => $count->location_id, 'batch_id' => $line->batch_id])
            ->value('quantity');

        if ($expected !== $line->expected_qty) {
            $line->update(['expected_qty' => $expected, 'expected_recalculated' => true]);
        }
    }

    /**
     * Moves the difference, not the counted quantity: stock may have moved since.
     */
    private function adjust(User $user, StockCount $count, StockCountLine $line): void
    {
        $difference = $line->difference();

        $this->ledger->move(
            $line->batch,
            $difference < 0 ? $count->location : null,
            $difference > 0 ? $count->location : null,
            abs($difference),
            StockMovementKind::CountAdjustment,
            StockMovementRefType::StockCount,
            $count->id,
            $user,
        );

        StockDiscrepancy::query()->create([
            'location_id' => $count->location_id,
            'item_id' => $line->batch->item_id,
            'batch_id' => $line->batch_id,
            'expected' => $line->expected_qty,
            'actual' => $line->actual_qty,
            'source' => DiscrepancySource::StockCount,
            'ref_type' => StockMovementRefType::StockCount->value,
            'ref_id' => $count->id,
        ]);
    }

    /**
     * Those who hold the permission, and whoever they delegated it to today,
     * unless the count is the delegate's own to them.
     *
     * @return Collection<int, User>
     */
    private function approvers(StockCount $count): Collection
    {
        $holders = User::permission(self::APPROVE)->whereNull('deactivated_at')->pluck('users.id');

        return User::query()
            ->whereNull('deactivated_at')
            ->where(fn (Builder $either) => $either
                ->whereIn('id', $holders)
                ->orWhereIn('id', Delegation::query()->current()
                    ->whereIn('delegator_id', $holders)
                    ->whereNotIn('delegate_id', array_filter([$count->created_by, $count->assigned_to]))
                    ->select('delegate_id')))
            ->get();
    }

    private function tell(?User $user, NotificationType $type, StockCount $count): void
    {
        if ($user !== null && ! $user->isDeactivated()) {
            $user->notify($this->notification($type, $count));
        }
    }

    private function notification(NotificationType $type, StockCount $count): UserNotification
    {
        return (new UserNotification($type, $count->location->displayName(), $count->id))->afterCommit();
    }
}
