<?php

namespace App\Actions;

use App\Enums\AgentReturnStatus;
use App\Enums\AuditAction;
use App\Enums\BatchStatus;
use App\Enums\DiscrepancySource;
use App\Enums\ErrorCode;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\AgentReturn;
use App\Models\AgentReturnLine;
use App\Models\Batch;
use App\Models\ListEntry;
use App\Models\Location;
use App\Models\StockDiscrepancy;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Asks to send an agent's stock back, decides on it, and confirms what arrived.
 */
final readonly class SaveAgentReturn
{
    private const string DECIDE = 'returns.decide';

    private const string RECALL = 'BATCH_RECALL';

    public function __construct(private StockLedger $ledger) {}

    /**
     * No stock is held: the agent may still use it until the return is approved.
     *
     * @param  array{reason_id?: int|string|null, note?: ?string, lines: array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}>}  $data  Validated.
     */
    public function create(User $user, int $agentId, array $data): AgentReturn
    {
        return DB::transaction(function () use ($user, $agentId, $data): AgentReturn {
            // A suspended batch goes back because of the recall, whatever was said.
            $isRecall = Batch::query()->whereKey(array_column($data['lines'], 'batch_id'))->where('status', BatchStatus::Suspended)->exists();

            $return = AgentReturn::query()->create([
                'agent_id' => $agentId,
                'status' => AgentReturnStatus::Pending,
                'reason_id' => $isRecall
                    ? ListEntry::query()->where(['list_key' => ListKey::AgentReturnReasons, 'system_key' => self::RECALL])->valueOrFail('id')
                    : (int) $data['reason_id'],
                'note' => $data['note'] ?? null,
                'created_on_behalf_of_agent' => $user->agent_id === null,
                'created_by' => $user->id,
                'created_at' => now(),
            ]);

            foreach ($data['lines'] as $line) {
                $return->lines()->create(['batch_id' => (int) $line['batch_id'], 'quantity' => (int) $line['quantity']]);
            }

            $return->recordAudit(AuditAction::AgentReturnCreate, after: $return->auditSnapshot());
            $this->tell($this->holdersOf(SystemRole::SalesManager)->reject(fn (User $manager): bool => $manager->is($user)), NotificationType::AgentReturnRequested, $return);

            return $return;
        });
    }

    /**
     * Approved units are on their way to the warehouse.
     *
     * @param  array{decision: string, to_location_id?: int|string|null, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was decided already, the user may not decide
     *                      on it, or the agent no longer has the stock.
     */
    public function decide(User $user, AgentReturn $return, array $data): AgentReturn
    {
        return DB::transaction(function () use ($user, $return, $data): AgentReturn {
            $return = AgentReturn::query()->lockForUpdate()->findOrFail($return->id);
            $user->ensureMayDecide(self::DECIDE, $return->created_by);

            if ($return->status !== AgentReturnStatus::Pending) {
                $this->refuseAsDecided($return);
            }

            $onBehalfOf = $user->actingOnBehalfOf(self::DECIDE);
            $approved = $data['decision'] === 'APPROVED';

            $return->audited(AuditAction::AgentReturnDecide, function () use ($user, $return, $data, $approved, $onBehalfOf): void {
                if ($approved) {
                    $this->holdLines($return);
                }

                $return->update([
                    'status' => $approved ? AgentReturnStatus::InTransit : AgentReturnStatus::Rejected,
                    'to_location_id' => $approved ? (int) $data['to_location_id'] : null,
                    'decision_reason' => $data['reason'] ?? null,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'on_behalf_of_id' => $onBehalfOf?->id,
                ]);
            }, $onBehalfOf);

            $approved ? $this->announceApproval($return) : $this->announceRejection($user, $return);

            return $return;
        });
    }

    /**
     * Moves what arrived to the warehouse. What did not stays in the agent's
     * balance, recorded as a discrepancy of theirs.
     *
     * @param  array<int, int>  $short  The quantity that arrived of each short line, by line.
     *
     * @throws ApiException When it is not on its way.
     */
    public function receive(User $user, AgentReturn $return, array $short): AgentReturn
    {
        return DB::transaction(function () use ($user, $return, $short): AgentReturn {
            $return = AgentReturn::query()->lockForUpdate()->findOrFail($return->id);

            if ($return->status !== AgentReturnStatus::InTransit) {
                $this->refuseAsMoved($return);
            }

            $store = Location::query()->where('agent_id', $return->agent_id)->firstOrFail();
            $warehouse = Location::query()->findOrFail($return->to_location_id);

            $return->audited(AuditAction::AgentReturnReceive, function () use ($user, $return, $short, $store, $warehouse): void {
                // In batch order, like every other writer of several balances.
                foreach ($return->lines()->with('batch.item')->get()->sortBy('batch_id') as $line) {
                    $this->receiveLine($user, $return, $line, $store, $warehouse, $short[$line->id] ?? $line->quantity);
                }

                $return->update(['status' => AgentReturnStatus::Received, 'received_by' => $user->id, 'received_at' => now()]);
            });

            $this->tell(
                $this->accountsOf($return->agent_id)->merge($this->holdersOf(SystemRole::SalesManager)),
                NotificationType::AgentReturnReceived,
                $return,
            );

            return $return;
        });
    }

    private function receiveLine(User $user, AgentReturn $return, AgentReturnLine $line, Location $store, Location $warehouse, int $arrived): void
    {
        if ($arrived > 0) {
            $this->ledger->move($line->batch, $store, $warehouse, $arrived, StockMovementKind::AgentReturn, StockMovementRefType::AgentReturn, $return->id, $user, consumesHold: true);
        } else {
            $this->ledger->release(StockMovementRefType::AgentReturn, $return->id, batchId: $line->batch_id);
        }

        $line->update(['received_quantity' => $arrived]);

        if ($arrived < $line->quantity) {
            StockDiscrepancy::query()->create([
                'location_id' => $store->id,
                'item_id' => $line->batch->item_id,
                'batch_id' => $line->batch_id,
                'expected' => $line->quantity,
                'actual' => $arrived,
                'source' => DiscrepancySource::AgentReturn,
                'ref_type' => StockMovementRefType::AgentReturn->value,
                'ref_id' => $return->id,
            ]);
        }
    }

    /**
     * @throws ApiException Under the line that the agent can no longer send.
     */
    private function holdLines(AgentReturn $return): void
    {
        $store = Location::query()->where('agent_id', $return->agent_id)->firstOrFail();
        // Their place in the request, as the response names them.
        $lines = $return->lines()->with('batch')->get()->values();

        foreach ($lines->sortBy('batch_id') as $index => $line) {
            try {
                $this->ledger->hold($store, $line->batch, $line->quantity, StockHoldKind::InTransit, StockMovementRefType::AgentReturn, $return->id);
            } catch (ApiException $exception) {
                throw ApiException::forField($exception->errorCode, "lines.{$index}.quantity");
            }
        }
    }

    private function announceApproval(AgentReturn $return): void
    {
        $this->tell(
            $this->accountsOf($return->agent_id)->merge($this->holdersOf(SystemRole::Logistics)),
            NotificationType::AgentReturnApproved,
            $return,
        );
    }

    /**
     * The contract links `return_decided` to a customer's return: the agent is
     * told without a record to open. Who asked in the agent's place is told
     * too, since the agent may have no account left to hear it.
     */
    private function announceRejection(User $decider, AgentReturn $return): void
    {
        $told = $this->accountsOf($return->agent_id);
        $creator = $return->creator;

        if ($return->created_on_behalf_of_agent && ! $creator->is($decider) && ! $creator->isDeactivated()) {
            $told->push($creator);
        }

        Notification::send($told, (new UserNotification(NotificationType::ReturnDecided, $return->reference()))->afterCommit());
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $users
     */
    private function tell(\Illuminate\Support\Collection $users, NotificationType $type, AgentReturn $return): void
    {
        Notification::send($users, (new UserNotification($type, $return->reference(), $return->id))->afterCommit());
    }

    /**
     * @return Collection<int, User>
     */
    private function accountsOf(int $agentId): Collection
    {
        return User::query()->where('agent_id', $agentId)->whereNull('deactivated_at')->get();
    }

    /**
     * @return Collection<int, User>
     */
    private function holdersOf(SystemRole $role): Collection
    {
        return User::role($role->value, config()->string('auth.defaults.guard'))->whereNull('deactivated_at')->get();
    }

    private function refuseAsDecided(AgentReturn $return): never
    {
        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $return->status,
            'decided_by' => $return->decider === null ? null : new UserRefResource($return->decider),
            'decided_at' => $return->decided_at,
            'reason' => $return->decision_reason,
            'on_behalf_of' => $return->onBehalfOf === null ? null : new UserRefResource($return->onBehalfOf),
        ]);
    }

    private function refuseAsMoved(AgentReturn $return): never
    {
        [$by, $at] = $return->status === AgentReturnStatus::Received
            ? [$return->receiver, $return->received_at]
            : [$return->decider, $return->decided_at];

        throw new ApiException(ErrorCode::InvalidStatus, details: [
            'current_status' => $return->status,
            'changed_by' => $by === null ? null : new UserRefResource($by),
            'changed_at' => $at,
        ]);
    }
}
