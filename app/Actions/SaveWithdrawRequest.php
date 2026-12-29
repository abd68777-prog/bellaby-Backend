<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DiscrepancySource;
use App\Enums\ErrorCode;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\NotificationType;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\WithdrawStatus;
use App\Exceptions\ApiException;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockDiscrepancy;
use App\Models\User;
use App\Models\WithdrawRequest;
use App\Models\WithdrawRequestLine;
use App\Notifications\UserNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Asks a representative to hand samples back, takes the request back, and
 * confirms the handover: by them from the app, or for them once their account
 * is closed.
 */
final readonly class SaveWithdrawRequest
{
    public function __construct(
        private StockLedger $ledger,
        private RaiseFlag $flags,
    ) {}

    /**
     * No stock is held: the representative's balance changes at the handover.
     *
     * @param  array{rep_id: int|string, to_location_id: int|string, reason: string, lines: array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}>}  $data  Validated.
     */
    public function create(User $user, array $data): WithdrawRequest
    {
        return DB::transaction(function () use ($user, $data): WithdrawRequest {
            $request = WithdrawRequest::query()->create([
                'rep_id' => (int) $data['rep_id'],
                'to_location_id' => (int) $data['to_location_id'],
                'status' => WithdrawStatus::Requested,
                'reason' => $data['reason'],
                'created_by' => $user->id,
                'created_at' => now(),
            ]);

            foreach ($data['lines'] as $line) {
                $request->lines()->create(['batch_id' => (int) $line['batch_id'], 'requested_quantity' => (int) $line['quantity']]);
            }

            $request->recordAudit(AuditAction::WithdrawRequestCreate, after: $request->auditSnapshot());
            $this->tellRep($request, NotificationType::WithdrawRequested);

            return $request;
        });
    }

    /**
     * @throws ApiException When it was handed over or cancelled already.
     */
    public function cancel(User $user, WithdrawRequest $request, string $reason): WithdrawRequest
    {
        return DB::transaction(function () use ($user, $request, $reason): WithdrawRequest {
            $request = $this->lockRequested($request);

            $request->audited(AuditAction::WithdrawRequestCancel, fn () => $request->update([
                'status' => WithdrawStatus::Cancelled,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]));

            $this->tellRep($request, NotificationType::WithdrawCancelled);

            return $request;
        });
    }

    /**
     * The representative hands the goods over from the app. Less than asked may
     * come back: the difference is recorded against them. They had it in hand,
     * so their balance may go below zero.
     *
     * @param  WithdrawRequest  $request  Theirs, requested and locked, in a transaction.
     * @param  array<int, int>  $actual  The quantity of each line of the request, by line.
     * @return bool Whether less came back than was asked.
     */
    public function handOverFromApp(User $rep, WithdrawRequest $request, array $actual, CarbonInterface $at): bool
    {
        $request->load(['lines.batch.item', 'toLocation']);
        $from = $rep->stockLocation()->firstOrFail();
        $short = false;

        $request->audited(AuditAction::WithdrawRequestConfirm, function () use ($rep, $request, $actual, $at, $from, &$short): void {
            // In batch order, like every other writer of several balances.
            foreach ($request->lines->sortBy('batch_id') as $line) {
                $quantity = $actual[$line->id];
                $this->handOver($rep, $request, $line, $from, $quantity, $at);
                $line->update(['actual_quantity' => $quantity]);

                if ($quantity < $line->requested_quantity) {
                    $this->recordShortfall($rep, $request, $line, $from, $quantity);
                    $short = true;
                }
            }

            $request->update(['status' => WithdrawStatus::HandedOver, 'confirmed_by' => $rep->id, 'confirmed_at' => $at]);
        });

        return $short;
    }

    /**
     * Moves what actually came back. Where that differs from what the books say
     * the representative holds, the difference is recorded against them.
     *
     * @param  array<int, int>  $actual  The quantity of each batch of the request, by batch.
     * @return array{WithdrawRequest, list<array{line: WithdrawRequestLine, rep_balance: int, actual: int, discrepancy: StockDiscrepancy}>}
     *
     * @throws ApiException When it is no longer requested, or the account is open again.
     */
    public function confirmOnBehalf(User $user, WithdrawRequest $request, array $actual): array
    {
        return DB::transaction(function () use ($user, $request, $actual): array {
            $request = $this->lockRequested($request);
            // Shared, so that the account cannot be reopened meanwhile.
            $rep = User::query()->sharedLock()->findOrFail($request->rep_id);

            if (! $rep->isDeactivated()) {
                throw new ApiException(ErrorCode::RepActive);
            }

            $request->load(['lines.batch.item', 'toLocation']);
            $from = $rep->stockLocation()->firstOrFail();
            $differences = [];

            $request->audited(AuditAction::WithdrawRequestConfirmOnBehalf, function () use ($user, $request, $actual, $from, &$differences): void {
                // In batch order, like every other writer of several balances.
                foreach ($request->lines->sortBy('batch_id') as $line) {
                    $quantity = $actual[$line->batch_id];
                    $balance = $this->handOver($user, $request, $line, $from, $quantity);
                    $line->update(['actual_quantity' => $quantity]);

                    if ($quantity !== $balance) {
                        $differences[] = [
                            'line' => $line,
                            'rep_balance' => $balance,
                            'actual' => $quantity,
                            'discrepancy' => StockDiscrepancy::query()->create([
                                'location_id' => $from->id,
                                'item_id' => $line->batch->item_id,
                                'batch_id' => $line->batch_id,
                                'expected' => $balance,
                                'actual' => $quantity,
                                'source' => DiscrepancySource::WithdrawOnBehalf,
                                'ref_type' => StockMovementRefType::WithdrawRequest->value,
                                'ref_id' => $request->id,
                            ]),
                        ];
                    }
                }

                $request->update([
                    'status' => WithdrawStatus::HandedOver,
                    'confirmed_by' => $user->id,
                    'confirmed_at' => now(),
                    'confirmed_on_behalf' => true,
                ]);
            });

            return [$request, $differences];
        });
    }

    /**
     * @return int What the representative had of the batch before it, held
     *             units aside.
     */
    private function handOver(User $user, WithdrawRequest $request, WithdrawRequestLine $line, Location $from, int $quantity, ?CarbonInterface $at = null): int
    {
        // The movement locks the places in their order, so it comes before the
        // read, which then adds back what it took.
        if ($quantity > 0) {
            $this->ledger->move($line->batch, $from, $request->toLocation, $quantity, StockMovementKind::Withdraw, StockMovementRefType::WithdrawRequest, $request->id, $user, $at);
        }

        $balance = StockBalance::query()->where(['location_id' => $from->id, 'batch_id' => $line->batch_id])->lockForUpdate()->first();

        return ($balance === null ? 0 : $balance->on_hand - $balance->held) + $quantity;
    }

    private function recordShortfall(User $rep, WithdrawRequest $request, WithdrawRequestLine $line, Location $from, int $quantity): void
    {
        $discrepancy = StockDiscrepancy::query()->create([
            'location_id' => $from->id,
            'item_id' => $line->batch->item_id,
            'batch_id' => $line->batch_id,
            'expected' => $line->requested_quantity,
            'actual' => $quantity,
            'source' => DiscrepancySource::WithdrawHandover,
            'ref_type' => StockMovementRefType::WithdrawRequest->value,
            'ref_id' => $request->id,
        ]);

        $flag = $this->flags->handle($rep, FlagType::StockDiscrepancy, FlagRefType::StockDiscrepancy, $discrepancy->id, [
            'item' => $line->batch->item->name,
            'batch_no' => $line->batch->batch_no,
            'expected' => $line->requested_quantity,
            'actual' => $quantity,
            'difference' => $quantity - $line->requested_quantity,
            'source' => 'WITHDRAW',
            'withdraw_request_id' => $request->id,
        ]);
        $discrepancy->update(['flag_id' => $flag->id]);
    }

    private function lockRequested(WithdrawRequest $request): WithdrawRequest
    {
        $request = WithdrawRequest::query()->lockForUpdate()->findOrFail($request->id);

        // The contract's `Error` here carries no current status.
        if ($request->status !== WithdrawStatus::Requested) {
            throw new ApiException(ErrorCode::InvalidStatus);
        }

        return $request;
    }

    private function tellRep(WithdrawRequest $request, NotificationType $type): void
    {
        $rep = $request->rep()->firstOrFail();

        if (! $rep->isDeactivated()) {
            $rep->notify((new UserNotification($type, $request->reference(), $request->id))->afterCommit());
        }
    }
}
