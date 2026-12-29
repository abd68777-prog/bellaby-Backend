<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\DeliveryDecision;
use App\Enums\DeliveryRequestType;
use App\Enums\DeliveryStatus;
use App\Enums\DisputeStatus;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Delegation;
use App\Models\Delivery;
use App\Models\Dispute;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Records what an agent delivers to a customer, and what becomes of the debt.
 */
final readonly class SaveDelivery
{
    private const string APPROVE = 'deliveries.approve';

    public function __construct(private StockLedger $ledger, private BusinessCalendar $calendar) {}

    /**
     * The units leave the agent's stock, at the prices of today.
     *
     * @param  array{customer_id: int|string, expected_payment_date: string, note?: ?string, lines: array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}>}  $data  Validated.
     *
     * @throws ApiException When a batch was suspended meanwhile or the stock is gone.
     */
    public function create(User $user, array $data): Delivery
    {
        return DB::transaction(function () use ($user, $data): Delivery {
            $customer = Customer::query()->lockForUpdate()->findOrFail((int) $data['customer_id']);
            $store = Location::query()->where('agent_id', $user->agent_id)->firstOrFail();
            // Shared, so that none is suspended while it leaves.
            $batches = $this->lockBatches($data['lines']);
            $lines = $this->priced($data['lines'], $batches);

            $delivery = Delivery::query()->create([
                'agent_id' => $user->agent_id,
                'customer_id' => $customer->id,
                'status' => DeliveryStatus::Unpaid,
                'delivered_at' => now(),
                'expected_payment_date' => $data['expected_payment_date'],
                'note' => $data['note'] ?? null,
                'estimated_value' => (string) $this->total($lines),
                'created_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                $delivery->lines()->create(['batch_id' => $line['batch']->id, 'quantity' => $line['quantity'], 'unit_price' => (string) $line['unit_price']]);
            }

            // In batch order, like every other writer of several balances.
            foreach (collect($lines)->sortBy(fn (array $line): int => $line['batch']->id) as $line) {
                $this->ledger->move($line['batch'], $store, null, $line['quantity'], StockMovementKind::Delivery, StockMovementRefType::Delivery, $delivery->id, $user);
            }

            $customer->forceFill([
                'first_delivery_at' => $customer->first_delivery_at ?? $delivery->delivered_at,
                'last_delivery_at' => $delivery->delivered_at,
            ])->save();
            $delivery->recordAudit(AuditAction::DeliveryCreate, after: $delivery->auditSnapshot());

            return $delivery;
        });
    }

    /**
     * The lines with the price each would be delivered at. Nothing is saved.
     *
     * @param  array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}>  $lines  Validated.
     * @param  Collection<int, Batch>  $batches  Of those lines, by id, with their items' current prices.
     * @return list<array{batch: Batch, quantity: int, unit_price: Money, line_value: Money}>
     */
    public function priced(array $lines, Collection $batches): array
    {
        return array_values(array_map(function (array $line) use ($batches): array {
            $batch = $batches[(int) $line['batch_id']];
            $price = Money::of((string) $batch->item->currentPrice?->amount);

            return ['batch' => $batch, 'quantity' => (int) $line['quantity'], 'unit_price' => $price, 'line_value' => $price->times((int) $line['quantity'])];
        }, $lines));
    }

    /**
     * @param  list<array{batch: Batch, quantity: int, unit_price: Money, line_value: Money}>  $lines
     */
    public function total(array $lines): Money
    {
        return array_reduce($lines, fn (Money $sum, array $line): Money => $sum->plus($line['line_value']), Money::of(0));
    }

    /**
     * The money was received.
     *
     * @throws ApiException When it is not unpaid.
     */
    public function collect(Delivery $delivery): Delivery
    {
        return DB::transaction(function () use ($delivery): Delivery {
            $delivery = $this->lockUnpaid($delivery);
            $delivery->audited(AuditAction::DeliveryCollect, fn () => $delivery->update(['status' => DeliveryStatus::Paid, 'collected_at' => now()]));

            return $delivery;
        });
    }

    /**
     * Asks to cancel or write off. It stays owed until decided.
     *
     * @param  array{type: string, reason: string}  $data  Validated.
     *
     * @throws ApiException When it is not unpaid.
     */
    public function requestApproval(User $user, Delivery $delivery, array $data): Delivery
    {
        return DB::transaction(function () use ($user, $delivery, $data): Delivery {
            $delivery = $this->lockUnpaid($delivery);
            $this->ensureReturnsAllow($delivery, DeliveryRequestType::from($data['type']));

            $delivery->audited(AuditAction::DeliveryRequestApproval, fn () => $delivery->update([
                'status' => DeliveryStatus::ApprovalPending,
                'request_type' => $data['type'],
                'request_reason' => $data['reason'],
                'requested_at' => now(),
                'requested_by' => $user->id,
                // Those of an earlier request that was refused.
                'decision' => null,
                'decision_reason' => null,
                'decided_by' => null,
                'decided_at' => null,
                'on_behalf_of_id' => null,
            ]));

            Notification::send($this->approvers($user), (new UserNotification(NotificationType::DeliveryApprovalRequested, $delivery->reference(), $delivery->id))->afterCommit());

            return $delivery;
        });
    }

    /**
     * Approving a cancellation puts the units back with the agent; approving a
     * write-off only closes the debt. Refusing leaves it owed.
     *
     * @param  array{decision: string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When there is nothing to decide, or the user may not.
     */
    public function decide(User $user, Delivery $delivery, array $data): Delivery
    {
        return DB::transaction(function () use ($user, $delivery, $data): Delivery {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            // A cancellation changes the customer too. It is locked before the
            // stock, in the order a new delivery takes them, and before the
            // first plain read, so that no read is stale.
            if ($delivery->request_type === DeliveryRequestType::Cancel) {
                Customer::query()->lockForUpdate()->findOrFail($delivery->customer_id);
            }

            $user->ensureMayDecide(self::APPROVE, $delivery->created_by, $delivery->requested_by);

            if ($delivery->status !== DeliveryStatus::ApprovalPending) {
                $this->refuseToDecide($delivery);
            }

            $decision = DeliveryDecision::from($data['decision']);
            $onBehalfOf = $user->actingOnBehalfOf(self::APPROVE);
            $cancels = $decision === DeliveryDecision::Approved && $delivery->request_type === DeliveryRequestType::Cancel;
            $status = match (true) {
                $decision === DeliveryDecision::Rejected => DeliveryStatus::Unpaid,
                $cancels => DeliveryStatus::Cancelled,
                default => DeliveryStatus::WrittenOff,
            };

            $delivery->audited(AuditAction::DeliveryDecide, function () use ($user, $delivery, $data, $decision, $status, $onBehalfOf, $cancels): void {
                if ($cancels) {
                    $this->putBack($user, $delivery);
                }

                $delivery->update([
                    'status' => $status,
                    'decision' => $decision,
                    'decision_reason' => $data['reason'] ?? null,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'on_behalf_of_id' => $onBehalfOf?->id,
                ]);
            }, $onBehalfOf);

            if ($cancels) {
                $this->redateCustomer($delivery->customer_id);
            }

            $requester = $delivery->requester;

            if ($requester !== null && ! $requester->isDeactivated()) {
                $requester->notify((new UserNotification(NotificationType::DeliveryApprovalDecided, $delivery->reference(), $delivery->id))->afterCommit());
            }

            return $delivery;
        });
    }

    /**
     * Opens a legal file for the debt, which can still be collected.
     *
     * @throws ApiException When it has an open file, or is not unpaid.
     */
    public function refer(User $user, Delivery $delivery, ?string $note): Dispute
    {
        return DB::transaction(function () use ($user, $delivery, $note): Dispute {
            $delivery = Delivery::query()->lockForUpdate()->with('customer')->findOrFail($delivery->id);

            if (Dispute::query()->where('delivery_id', $delivery->id)->whereNotIn('status', DisputeStatus::closed())->exists()) {
                throw new ApiException(ErrorCode::AlreadyReferred);
            }

            // The contract's `Error` here carries no current status.
            if ($delivery->status !== DeliveryStatus::Unpaid) {
                throw new ApiException(ErrorCode::InvalidStatus);
            }

            $dispute = Dispute::query()->create([
                'title' => "دين متعثر: {$delivery->customer->name} — {$delivery->reference()}",
                'delivery_id' => $delivery->id,
                'customer_id' => $delivery->customer_id,
                'status' => DisputeStatus::Stage1,
                'description' => $note,
                'opened_by' => $user->id,
                'created_at' => now(),
            ]);
            $delivery->recordAudit(AuditAction::DeliveryReferDispute, after: ['dispute_id' => $dispute->id]);

            $legal = User::role(SystemRole::Legal->value, config()->string('auth.defaults.guard'))->whereNull('deactivated_at')->get();
            Notification::send($legal, (new UserNotification(NotificationType::DisputeReferred, $delivery->reference(), $dispute->id))->afterCommit());

            return $dispute;
        });
    }

    /**
     * @param  array<int, array{batch_id: int|string}>  $lines
     * @return Collection<int, Batch>
     *
     * @throws ApiException
     */
    private function lockBatches(array $lines): Collection
    {
        $batches = Batch::query()->whereKey(array_column($lines, 'batch_id'))->orderBy('id')->sharedLock()->get()->keyBy('id');
        $batches->load('item.currentPrice');
        $today = $this->calendar->today();

        foreach ($batches as $batch) {
            if ($batch->expiry_date < $today) {
                throw new ApiException(ErrorCode::BatchExpired);
            }

            if ($batch->status === BatchStatus::Suspended) {
                throw new ApiException(ErrorCode::BatchSuspended);
            }
        }

        return $batches;
    }

    /**
     * Reverses the delivery's movements.
     */
    private function putBack(User $user, Delivery $delivery): void
    {
        $movements = StockMovement::query()
            ->where(['ref_type' => StockMovementRefType::Delivery, 'ref_id' => $delivery->id, 'kind' => StockMovementKind::Delivery])
            ->orderBy('batch_id')
            ->get();

        foreach ($movements as $movement) {
            $this->ledger->move(
                Batch::query()->with('item')->findOrFail($movement->batch_id),
                null,
                Location::query()->findOrFail($movement->from_location_id),
                $movement->quantity,
                StockMovementKind::Reversal,
                StockMovementRefType::Delivery,
                $delivery->id,
                $user,
                reversesId: $movement->id,
            );
        }
    }

    /**
     * The customer's first and last delivery, without the cancelled ones. The
     * customer is locked by the caller.
     */
    private function redateCustomer(int $customerId): void
    {
        $customer = Customer::query()->findOrFail($customerId);
        $deliveries = Delivery::query()->where('customer_id', $customerId)->where('status', '!=', DeliveryStatus::Cancelled);

        $customer->forceFill([
            'first_delivery_at' => (clone $deliveries)->min('delivered_at'),
            'last_delivery_at' => (clone $deliveries)->max('delivered_at'),
        ])->save();
    }

    /**
     * A return that waits must be decided first. One that was accepted shows
     * that the delivery happened, and its units are accounted for already, so
     * cancelling would bring them back twice.
     *
     * @throws ValidationException
     */
    private function ensureReturnsAllow(Delivery $delivery, DeliveryRequestType $type): void
    {
        $lines = $delivery->lines()->lockForUpdate()->get();
        $problem = match (true) {
            $lines->sum('returned_pending') > 0 => 'validation.return_pending',
            $type === DeliveryRequestType::Cancel && $lines->sum('returned_accepted') > 0 => 'validation.return_accepted',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['type' => __($problem)]);
        }
    }

    private function lockUnpaid(Delivery $delivery): Delivery
    {
        $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

        if ($delivery->status !== DeliveryStatus::Unpaid) {
            throw $this->wrongStatus($delivery);
        }

        return $delivery;
    }

    private function wrongStatus(Delivery $delivery): ApiException
    {
        // Who last changed it, and when, by where it is now.
        [$by, $at] = match ($delivery->status) {
            DeliveryStatus::Paid => [null, $delivery->collected_at],
            DeliveryStatus::ApprovalPending => [$delivery->requester, $delivery->requested_at],
            default => [$delivery->decider, $delivery->decided_at],
        };

        return new ApiException(ErrorCode::InvalidStatus, details: [
            'current_status' => $delivery->status,
            'changed_by' => $by === null ? null : new UserRefResource($by),
            'changed_at' => $at,
        ]);
    }

    /**
     * Another decision came first, or nothing was asked.
     */
    private function refuseToDecide(Delivery $delivery): never
    {
        if ($delivery->decision === null) {
            throw $this->wrongStatus($delivery);
        }

        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $delivery->status,
            'decided_by' => $delivery->decider === null ? null : new UserRefResource($delivery->decider),
            'decided_at' => $delivery->decided_at,
            'reason' => $delivery->decision_reason,
            'on_behalf_of' => $delivery->onBehalfOf === null ? null : new UserRefResource($delivery->onBehalfOf),
        ]);
    }

    /**
     * Who may decide: holders of the permission and their delegates.
     *
     * @return Collection<int, User>
     */
    private function approvers(User $requester): Collection
    {
        $holders = User::permission(self::APPROVE)->whereNull('deactivated_at')->pluck('users.id');

        return User::query()
            ->whereNull('deactivated_at')
            ->where(fn (Builder $either) => $either
                ->whereIn('id', $holders)
                ->orWhereIn('id', Delegation::query()->current()
                    ->whereIn('delegator_id', $holders)
                    ->where('delegate_id', '!=', $requester->id)
                    ->select('delegate_id')))
            ->get();
    }
}
