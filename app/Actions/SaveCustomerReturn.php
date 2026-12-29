<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ErrorCode;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\ReturnStatus;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\CustomerReturn;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Reports what a customer handed back, and decides on it. The delivery, then
 * its line, then the return are locked, in that order.
 */
final readonly class SaveCustomerReturn
{
    private const string DECIDE = 'returns.decide';

    private const string RECALL = 'BATCH_RECALL';

    public function __construct(private StockLedger $ledger) {}

    /**
     * Nothing moves and nothing changes in value until it is decided.
     *
     * @param  array{delivery_line_id: int|string, quantity: int|string, reason_id: int|string, note?: ?string, attachments?: ?list<string>}  $data  Validated.
     *
     * @throws ApiException When the delivery takes no returns, or too much is returned.
     */
    public function create(User $user, array $data): CustomerReturn
    {
        return DB::transaction(function () use ($user, $data): CustomerReturn {
            $deliveryId = DeliveryLine::query()->whereKey((int) $data['delivery_line_id'])->value('delivery_id');
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);
            $line = DeliveryLine::query()->lockForUpdate()->with('batch')->findOrFail((int) $data['delivery_line_id']);
            $quantity = (int) $data['quantity'];

            if (! in_array($delivery->status, [DeliveryStatus::Unpaid, DeliveryStatus::Paid], true)) {
                throw new ApiException(ErrorCode::InvalidStatus, details: ['current_status' => $delivery->status]);
            }

            if ($quantity > $line->returnable()) {
                throw ApiException::forField(ErrorCode::ReturnExceedsDelivered, 'quantity');
            }

            // A suspended batch comes back because of the recall, whatever was said.
            $reasonId = $line->batch->status === BatchStatus::Suspended
                ? ListEntry::query()->where(['list_key' => ListKey::ReturnReasons, 'system_key' => self::RECALL])->valueOrFail('id')
                : (int) $data['reason_id'];

            $return = CustomerReturn::query()->create([
                'delivery_line_id' => $line->id,
                'quantity' => $quantity,
                'reason_id' => $reasonId,
                'note' => $data['note'] ?? null,
                'status' => ReturnStatus::Pending,
                'created_by' => $user->id,
                'created_at' => now(),
            ]);
            $line->increment('returned_pending', $quantity);
            $return->attachments()->sync($data['attachments'] ?? []);
            $return->recordAudit(AuditAction::CustomerReturnCreate, after: $return->auditSnapshot());

            $managers = User::role(SystemRole::SalesManager->value, config()->string('auth.defaults.guard'))->whereNull('deactivated_at')->get();
            Notification::send($managers, (new UserNotification(NotificationType::ReturnReported, $return->reference(), $return->id))->afterCommit());

            return $return;
        });
    }

    /**
     * Accepted units are no longer owed for: restocked ones go back to the
     * agent's stock, damaged ones are gone. Rejected ones change nothing.
     *
     * @param  array{decision: string, responsibility?: ?string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was decided already, or the user may not decide on it.
     */
    public function decide(User $user, CustomerReturn $return, array $data): CustomerReturn
    {
        return DB::transaction(function () use ($user, $return, $data): CustomerReturn {
            $deliveryId = DeliveryLine::query()->whereKey($return->delivery_line_id)->value('delivery_id');
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);
            $line = DeliveryLine::query()->lockForUpdate()->with('batch.item')->findOrFail($return->delivery_line_id);
            $return = CustomerReturn::query()->lockForUpdate()->findOrFail($return->id);
            $user->ensureMayDecide(self::DECIDE, $return->created_by);

            if ($return->status !== ReturnStatus::Pending) {
                $this->refuseAsDecided($return);
            }

            $onBehalfOf = $user->actingOnBehalfOf(self::DECIDE);
            $decision = ReturnStatus::from($data['decision']);

            $return->audited(AuditAction::CustomerReturnDecide, function () use ($user, $return, $delivery, $line, $data, $decision, $onBehalfOf): void {
                $line->decrement('returned_pending', $return->quantity);

                if (in_array($decision, CustomerReturn::ACCEPTED, true)) {
                    $line->increment('returned_accepted', $return->quantity);
                    $returned = Money::of($line->unit_price)->times($return->quantity);
                    $delivery->update(['estimated_value' => (string) Money::of($delivery->estimated_value)->minus($returned)]);
                }

                if ($decision === ReturnStatus::Restocked) {
                    $store = Location::query()->where('agent_id', $delivery->agent_id)->firstOrFail();
                    $this->ledger->move($line->batch, null, $store, $return->quantity, StockMovementKind::CustomerReturn, StockMovementRefType::CustomerReturn, $return->id, $user);
                }

                $return->update([
                    'status' => $decision,
                    'responsibility' => $decision === ReturnStatus::Damaged ? $data['responsibility'] ?? null : null,
                    'decision_reason' => $data['reason'] ?? null,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'on_behalf_of_id' => $onBehalfOf?->id,
                ]);
            }, $onBehalfOf);

            $creator = $return->creator;

            if (! $creator->isDeactivated()) {
                $creator->notify((new UserNotification(NotificationType::ReturnDecided, $return->reference(), $return->id))->afterCommit());
            }

            return $return;
        });
    }

    private function refuseAsDecided(CustomerReturn $return): never
    {
        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $return->status,
            'decided_by' => $return->decider === null ? null : new UserRefResource($return->decider),
            'decided_at' => $return->decided_at,
            'reason' => $return->decision_reason,
            'on_behalf_of' => $return->onBehalfOf === null ? null : new UserRefResource($return->onBehalfOf),
        ]);
    }
}
