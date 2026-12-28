<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\ErrorCode;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Exceptions\ApiException;
use App\Models\Batch;
use App\Models\Location;
use App\Models\StockReceipt;
use App\Models\User;
use App\Support\BusinessCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Takes goods into a warehouse, and takes a wrong receipt back out. Batches are
 * resolved and stock is moved in a fixed order, whatever the order of the
 * lines, so that two receipts cannot wait for each other.
 */
final readonly class SaveStockReceipt
{
    public function __construct(
        private StockLedger $ledger,
        private BusinessCalendar $calendar,
    ) {}

    /**
     * @param  array{location_id: int|string, note?: ?string, received_on?: string, lines: array<int, array{item_id: int|string, batch_no: string, expiry_date: string, quantity: int|string}>}  $data  Validated.
     *
     * @throws ApiException When a batch was changed since the request was validated.
     */
    public function create(User $user, array $data): StockReceipt
    {
        return DB::transaction(function () use ($user, $data): StockReceipt {
            $warehouse = Location::query()->findOrFail($data['location_id']);
            $today = $this->calendar->today();
            $receivedOn = $data['received_on'] ?? $today;

            $receipt = StockReceipt::query()->create([
                'location_id' => $warehouse->id,
                'note' => $data['note'] ?? null,
                'received_on' => $receivedOn,
                'created_by' => $user->id,
                'received_at' => now(),
            ]);

            [$batches, $created] = $this->resolveBatches($data['lines']);

            // Recorded late, the goods count from the day they arrived.
            $occurredAt = $receivedOn === $today ? null : $this->calendar->startOfDay($receivedOn);
            $movements = [];

            foreach (collect($batches)->sortBy('id') as $index => $batch) {
                $movements[$index] = $this->ledger->move(
                    $batch,
                    null,
                    $warehouse,
                    (int) $data['lines'][$index]['quantity'],
                    StockMovementKind::Receipt,
                    StockMovementRefType::StockReceipt,
                    $receipt->id,
                    $user,
                    $occurredAt,
                );
            }

            foreach ($data['lines'] as $index => $line) {
                $receipt->lines()->create([
                    'batch_id' => $batches[$index]->id,
                    'quantity' => (int) $line['quantity'],
                    'batch_created' => $created[$index],
                    'stock_movement_id' => $movements[$index]->id,
                ]);
            }

            $receipt->recordAudit(AuditAction::StockReceiptCreate, after: $receipt->auditSnapshot());

            return $receipt;
        });
    }

    /**
     * Takes back every line, or none.
     *
     * @throws ApiException When it was reversed before, or some of the stock is no longer available.
     */
    public function reverse(User $user, StockReceipt $receipt, string $reason): StockReceipt
    {
        return DB::transaction(function () use ($user, $receipt, $reason): StockReceipt {
            $receipt = StockReceipt::query()->lockForUpdate()->findOrFail($receipt->id);

            if ($receipt->reversed_at !== null) {
                throw new ApiException(ErrorCode::AlreadyReversed);
            }

            $receipt->load(['location', 'lines.batch.item']);

            $receipt->audited(AuditAction::StockReceiptReverse, function () use ($user, $receipt, $reason): void {
                $short = [];

                foreach ($receipt->lines->sortBy('batch_id') as $index => $line) {
                    try {
                        $this->ledger->move(
                            $line->batch,
                            $receipt->location,
                            null,
                            $line->quantity,
                            StockMovementKind::Reversal,
                            StockMovementRefType::StockReceipt,
                            $receipt->id,
                            $user,
                            reversesId: $line->stock_movement_id,
                        );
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

                $receipt->update(['reversed_at' => now(), 'reversed_by' => $user->id, 'reverse_reason' => $reason]);
            });

            return $receipt;
        });
    }

    /**
     * Finds or adds the batch of each line, and locks it. A plain read would
     * miss a batch another request added or suspended since ours began. The
     * lock is shared: a movement of the same batch locks its balance first and
     * then shares the batch row, so an exclusive lock here would deadlock them.
     *
     * @param  array<int, array{item_id: int|string, batch_no: string, expiry_date: string, quantity: int|string}>  $lines
     * @return array{array<int, Batch>, array<int, bool>} The batches and whether each is new, both by line.
     */
    private function resolveBatches(array $lines): array
    {
        $batches = [];
        $created = [];
        $ordered = collect($lines)->sortBy(fn (array $line): array => [(int) $line['item_id'], mb_strtolower($line['batch_no'])]);

        foreach ($ordered as $index => $line) {
            $key = ['item_id' => (int) $line['item_id'], 'batch_no' => $line['batch_no']];
            $added = 0;

            // As in the ledger: inserting over an existing row would share-lock it.
            if (! Batch::query()->where($key)->exists()) {
                $added = Batch::query()->insertOrIgnore([
                    ...$key,
                    'expiry_date' => $line['expiry_date'],
                    'status' => BatchStatus::Active->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $batch = Batch::query()->where($key)->sharedLock()->firstOrFail();

            if ($batch->status === BatchStatus::Suspended) {
                throw ApiException::forField(ErrorCode::BatchSuspended, "lines.{$index}.batch_no");
            }

            if ($batch->expiry_date !== $line['expiry_date']) {
                throw ApiException::forField(ErrorCode::BatchExpiryMismatch, "lines.{$index}.expiry_date");
            }

            // Numbers the database holds equal, though they were written differently.
            foreach ($batches as $other) {
                if ($other->id === $batch->id) {
                    throw ApiException::forField(ErrorCode::ValidationFailed, "lines.{$index}.batch_no", __('validation.duplicate_line'));
                }
            }

            $batches[$index] = $batch;
            $created[$index] = $added === 1;
        }

        return [$batches, $created];
    }
}
