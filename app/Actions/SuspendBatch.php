<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\LocationType;
use App\Enums\NotificationType;
use App\Enums\RecallEventType;
use App\Exceptions\ApiException;
use App\Models\Batch;
use App\Models\RecallEvent;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Suspends a batch and lifts the suspension. No stock changes: a suspended
 * batch is only refused wherever it would move further from the warehouse.
 */
final readonly class SuspendBatch
{
    /**
     * @throws ApiException When it is suspended already.
     */
    public function suspend(User $user, Batch $batch, string $reason): Batch
    {
        return $this->change($user, $batch, $reason, RecallEventType::Suspend);
    }

    /**
     * @throws ApiException When it is not suspended.
     */
    public function unsuspend(User $user, Batch $batch, string $reason): Batch
    {
        return $this->change($user, $batch, $reason, RecallEventType::Unsuspend);
    }

    private function change(User $user, Batch $batch, string $reason, RecallEventType $type): Batch
    {
        $suspends = $type === RecallEventType::Suspend;
        $onBehalfOf = $user->actingOnBehalfOf($suspends ? 'batches.suspend' : 'batches.unsuspend');

        return DB::transaction(function () use ($user, $batch, $reason, $type, $suspends, $onBehalfOf): Batch {
            // First: it waits for transfers and receipts that read the batch.
            $batch = Batch::query()->lockForUpdate()->findOrFail($batch->id);

            if (($batch->status === BatchStatus::Suspended) === $suspends) {
                throw new ApiException($suspends ? ErrorCode::BatchAlreadySuspended : ErrorCode::BatchNotSuspended);
            }

            $batch->audited($suspends ? AuditAction::BatchSuspend : AuditAction::BatchUnsuspend, fn () => $batch->forceFill([
                'status' => $suspends ? BatchStatus::Suspended : BatchStatus::Active,
                'suspended_at' => $suspends ? now() : null,
                'suspended_by' => $suspends ? $user->id : null,
                'suspended_reason' => $suspends ? $reason : null,
            ])->save(), $onBehalfOf);

            RecallEvent::query()->create([
                'type' => $type,
                'batch_id' => $batch->id,
                'reason' => $reason,
                'user_id' => $user->id,
                'on_behalf_of_id' => $onBehalfOf?->id,
                'occurred_at' => now(),
            ]);

            $this->tellHolders($batch, $suspends ? NotificationType::BatchSuspended : NotificationType::BatchUnsuspended);

            return $batch;
        });
    }

    /**
     * The agents and representatives who have any of it, held units included.
     */
    private function tellHolders(Batch $batch, NotificationType $type): void
    {
        $holding = fn (string $column, LocationType $place): Builder => DB::table('stock_balances')
            ->join('locations', 'locations.id', 'stock_balances.location_id')
            ->where('stock_balances.batch_id', $batch->id)
            ->where('stock_balances.on_hand', '>', 0)
            ->where('locations.type', $place->value)
            ->select("locations.{$column}");

        $recipients = User::query()
            ->whereNull('deactivated_at')
            ->where(fn ($any) => $any
                ->whereIn('agent_id', $holding('agent_id', LocationType::Agent))
                ->orWhereIn('id', $holding('user_id', LocationType::Rep)))
            ->get();

        $body = "{$batch->item->name} — {$batch->batch_no}";

        Notification::send($recipients, (new UserNotification($type, $body, $batch->id))->afterCommit());
    }
}
