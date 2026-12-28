<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\LocationType;
use App\Enums\NotificationType;
use App\Enums\SampleRequestStatus;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\TransferStatus;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Batch;
use App\Models\Location;
use App\Models\SampleRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\UserNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Sends stock out of a warehouse, confirms its arrival, or takes it back.
 * Stock is held and moved in batch order, whatever the order of the lines, so
 * that two transfers cannot wait for each other.
 */
final readonly class SaveTransfer
{
    public function __construct(private StockLedger $ledger) {}

    /**
     * @param  array{from_location_id: int|string, to_location_id: int|string, sample_request_id?: int|string|null, note?: ?string, lines: array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}>}  $data  Validated.
     *
     * @throws ApiException When a batch was suspended or its stock taken since the request was validated.
     */
    public function create(User $user, array $data): Transfer
    {
        return DB::transaction(function () use ($user, $data): Transfer {
            // First: two dispatches of one request wait here for each other.
            $request = isset($data['sample_request_id']) ? $this->lockRequest((int) $data['sample_request_id']) : null;
            $from = Location::query()->findOrFail($data['from_location_id']);
            // Read after any suspension committed meanwhile. Shared, as in a receipt.
            $batches = Batch::query()->whereKey(array_column($data['lines'], 'batch_id'))->orderBy('id')->sharedLock()->get()->keyBy('id');

            $transfer = Transfer::query()->create([
                'from_location_id' => $from->id,
                'to_location_id' => (int) $data['to_location_id'],
                'status' => TransferStatus::InTransit,
                'sample_request_id' => $request?->id,
                'note' => $data['note'] ?? null,
                'created_by' => $user->id,
                'created_at' => now(),
            ]);

            foreach ($data['lines'] as $index => $line) {
                if ($batches[(int) $line['batch_id']]->status === BatchStatus::Suspended) {
                    throw ApiException::forField(ErrorCode::BatchSuspended, "lines.{$index}.batch_id");
                }

                $transfer->lines()->create(['batch_id' => (int) $line['batch_id'], 'quantity' => (int) $line['quantity']]);
            }

            $short = [];

            foreach (collect($data['lines'])->sortBy(fn (array $line): int => (int) $line['batch_id']) as $index => $line) {
                try {
                    $this->ledger->hold($from, $batches[(int) $line['batch_id']], (int) $line['quantity'], StockHoldKind::InTransit, StockMovementRefType::Transfer, $transfer->id);
                } catch (ApiException $exception) {
                    if ($exception->errorCode !== ErrorCode::InsufficientStock) {
                        throw $exception;
                    }

                    $short["lines.{$index}.quantity"] = [$exception->getMessage()];
                }
            }

            if ($short !== []) {
                ksort($short, SORT_NATURAL);

                throw new ApiException(ErrorCode::InsufficientStock, $short);
            }

            $transfer->recordAudit(AuditAction::TransferCreate, after: $transfer->auditSnapshot());
            $this->tellRecipient($transfer, NotificationType::TransferInTransit);

            if ($request !== null) {
                $this->closeRequest($request, $user, $data['lines']);
            }

            return $transfer;
        });
    }

    private function lockRequest(int $id): SampleRequest
    {
        $request = SampleRequest::query()->lockForUpdate()->findOrFail($id);

        // The contract gives this operation no 409.
        if ($request->status !== SampleRequestStatus::New) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'sample_request_id', __('validation.sample_request_closed'));
        }

        return $request;
    }

    /**
     * Dispatching less than asked, or nothing of an item, still closes it. The
     * transfer's own audit entry records who did it.
     *
     * @param  array<int, array{item_id: int|string, quantity: int|string}>  $lines
     */
    private function closeRequest(SampleRequest $request, User $user, array $lines): void
    {
        $sent = collect($lines)->groupBy('item_id')->map->sum('quantity');

        foreach ($request->lines as $line) {
            $line->update(['dispatched_quantity' => (int) $sent->get($line->item_id, 0)]);
        }

        $request->update(['status' => SampleRequestStatus::Dispatched, 'decided_by' => $user->id, 'decided_at' => now()]);

        $requester = $request->requester()->firstOrFail();

        if (! $requester->isDeactivated()) {
            $requester->notify((new UserNotification(NotificationType::SampleRequestDispatched, $request->reference(), $request->id))->afterCommit());
        }
    }

    /**
     * The whole of it arrived.
     *
     * @param  ?CarbonInterface  $at  When it did, if before now: a representative's device time.
     *
     * @throws ApiException When it is no longer in transit.
     */
    public function receive(User $user, Transfer $transfer, ?CarbonInterface $at = null): Transfer
    {
        return DB::transaction(function () use ($user, $transfer, $at): Transfer {
            $transfer = $this->lockInTransit($transfer);
            $transfer->load(['fromLocation', 'toLocation', 'lines.batch.item']);
            $at ??= now();

            $transfer->audited(AuditAction::TransferReceive, function () use ($user, $transfer, $at): void {
                foreach ($transfer->lines->sortBy('batch_id') as $line) {
                    $this->ledger->move(
                        $line->batch,
                        $transfer->fromLocation,
                        $transfer->toLocation,
                        $line->quantity,
                        StockMovementKind::Transfer,
                        StockMovementRefType::Transfer,
                        $transfer->id,
                        $user,
                        $at,
                        consumesHold: true,
                    );
                }

                $transfer->update(['status' => TransferStatus::Received, 'received_by' => $user->id, 'received_at' => $at]);
            });

            return $transfer;
        });
    }

    /**
     * Takes back what was sent by mistake, before anyone confirmed it.
     *
     * @throws ApiException When it is no longer in transit.
     */
    public function cancel(User $user, Transfer $transfer, string $reason): Transfer
    {
        return DB::transaction(function () use ($user, $transfer, $reason): Transfer {
            $transfer = $this->lockInTransit($transfer);

            $transfer->audited(AuditAction::TransferCancel, function () use ($user, $transfer, $reason): void {
                $this->ledger->release(StockMovementRefType::Transfer, $transfer->id);
                $transfer->update(['status' => TransferStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
            });

            $this->tellRecipient($transfer, NotificationType::TransferCancelled);

            return $transfer;
        });
    }

    private function lockInTransit(Transfer $transfer): Transfer
    {
        $transfer = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);

        if ($transfer->status !== TransferStatus::InTransit) {
            $changedBy = $transfer->receiver ?? $transfer->canceller;

            throw new ApiException(ErrorCode::InvalidStatus, details: [
                'current_status' => $transfer->status,
                'changed_by' => $changedBy === null ? null : new UserRefResource($changedBy),
                'changed_at' => $transfer->received_at ?? $transfer->cancelled_at,
            ]);
        }

        return $transfer;
    }

    private function tellRecipient(Transfer $transfer, NotificationType $type): void
    {
        $to = $transfer->toLocation()->firstOrFail();
        $recipients = User::query()
            ->whereNull('deactivated_at')
            ->when(
                $to->type === LocationType::Rep,
                fn ($query) => $query->whereKey($to->user_id),
                fn ($query) => $query->where('agent_id', $to->agent_id),
            )
            ->get();

        Notification::send($recipients, (new UserNotification($type, $transfer->reference(), $transfer->id))->afterCommit());
    }
}
