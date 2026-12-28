<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\ReturnStatus;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Batch;
use App\Models\DamageReport;
use App\Models\Location;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Reports damaged stock, and decides on the report.
 */
final readonly class SaveDamageReport
{
    private const string DECIDE = 'returns.decide';

    public function __construct(private StockLedger $ledger) {}

    /**
     * The units stay where they are, held, so that nothing else takes them.
     *
     * @param  array{location_id: int|string, reason_id: int|string, note?: ?string, attachments?: ?list<string>, lines: array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}>}  $data  Validated.
     *
     * @throws ApiException When the place lacks the stock.
     */
    public function create(User $user, array $data): DamageReport
    {
        return DB::transaction(function () use ($user, $data): DamageReport {
            $location = Location::query()->findOrFail((int) $data['location_id']);
            $report = DamageReport::query()->create([
                'location_id' => $location->id,
                'status' => ReturnStatus::Pending,
                'reason_id' => (int) $data['reason_id'],
                'note' => $data['note'] ?? null,
                'created_by' => $user->id,
                'created_at' => now(),
            ]);
            $batches = Batch::query()->findMany(array_column($data['lines'], 'batch_id'))->keyBy('id');

            foreach ($data['lines'] as $line) {
                $report->lines()->create(['batch_id' => (int) $line['batch_id'], 'quantity' => (int) $line['quantity']]);
            }

            // In batch order, like every other writer of several balances.
            foreach (collect($data['lines'])->sortBy(fn (array $line): int => (int) $line['batch_id']) as $line) {
                $this->ledger->hold($location, $batches[(int) $line['batch_id']], (int) $line['quantity'], StockHoldKind::Damage, StockMovementRefType::DamageReport, $report->id);
            }

            $report->attachments()->sync($data['attachments'] ?? []);
            $report->recordAudit(AuditAction::DamageReportCreate, after: $report->auditSnapshot());

            $managers = User::role(SystemRole::SalesManager->value, config()->string('auth.defaults.guard'))->whereNull('deactivated_at')->get();
            Notification::send($managers, (new UserNotification(NotificationType::DamageReported, $report->reference(), $report->id))->afterCommit());

            return $report;
        });
    }

    /**
     * Damaged units leave the stock; rejected ones become available again.
     *
     * @param  array{decision: string, responsibility?: ?string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException When it was decided already, or the user may not decide on it.
     */
    public function decide(User $user, DamageReport $report, array $data): DamageReport
    {
        return DB::transaction(function () use ($user, $report, $data): DamageReport {
            $report = DamageReport::query()->lockForUpdate()->findOrFail($report->id);
            $user->ensureMayDecide(self::DECIDE, $report->created_by);

            if ($report->status !== ReturnStatus::Pending) {
                $this->refuseAsDecided($report);
            }

            $onBehalfOf = $user->actingOnBehalfOf(self::DECIDE);
            $decision = ReturnStatus::from($data['decision']);

            $report->audited(AuditAction::DamageReportDecide, function () use ($user, $report, $data, $decision, $onBehalfOf): void {
                if ($decision === ReturnStatus::Damaged) {
                    foreach ($report->lines()->with('batch.item')->get()->sortBy('batch_id') as $line) {
                        $this->ledger->move($line->batch, $report->location, null, $line->quantity, StockMovementKind::Damage, StockMovementRefType::DamageReport, $report->id, $user, consumesHold: true);
                    }
                } else {
                    $this->ledger->release(StockMovementRefType::DamageReport, $report->id);
                }

                $report->update([
                    'status' => $decision,
                    'responsibility' => $decision === ReturnStatus::Damaged ? $data['responsibility'] ?? null : null,
                    'decision_reason' => $data['reason'] ?? null,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'on_behalf_of_id' => $onBehalfOf?->id,
                ]);
            }, $onBehalfOf);

            $this->tellAgent($report);

            return $report;
        });
    }

    private function refuseAsDecided(DamageReport $report): never
    {
        throw new ApiException(ErrorCode::AlreadyDecided, details: [
            'current_status' => $report->status,
            'decided_by' => $report->decider === null ? null : new UserRefResource($report->decider),
            'decided_at' => $report->decided_at,
            'reason' => $report->decision_reason,
            'on_behalf_of' => $report->onBehalfOf === null ? null : new UserRefResource($report->onBehalfOf),
        ]);
    }

    /**
     * The contract links `return_decided` to a customer's return, on an agent's
     * screen: only an agent is told, and without a record to open.
     */
    private function tellAgent(DamageReport $report): void
    {
        $creator = $report->creator;

        if ($creator->agent_id !== null && ! $creator->isDeactivated()) {
            $creator->notify((new UserNotification(NotificationType::ReturnDecided, $report->reference()))->afterCommit());
        }
    }
}
