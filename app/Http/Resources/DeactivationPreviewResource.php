<?php

namespace App\Http\Resources;

use App\Enums\AgentReturnStatus;
use App\Enums\LeaveStatus;
use App\Enums\ReturnStatus;
use App\Enums\StockCountStatus;
use App\Enums\TransferStatus;
use App\Enums\WithdrawStatus;
use App\Models\AgentReturn;
use App\Models\CustomerReturn;
use App\Models\DamageReport;
use App\Models\Delivery;
use App\Models\Leave;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\Task;
use App\Models\Transfer;
use App\Models\User;
use App\Models\WithdrawRequest;
use App\Support\Money;
use App\Support\Stock\BalanceLines;
use App\Support\Stock\Balances;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * The contract's `DeactivationPreview`: what still depends on an account.
 *
 * @mixin User
 */
class DeactivationPreviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $device = $this->currentDevice;
        $incoming = Transfer::query()
            ->whereIn('to_location_id', Location::query()->ofUser($this->id)->select('id'))
            ->where('status', TransferStatus::InTransit)
            ->orderBy('id')
            ->get();
        $withdrawals = WithdrawRequest::query()->where('rep_id', $this->id)->where('status', WithdrawStatus::Requested)->orderBy('id')->get();
        $counts = StockCount::query()->where('assigned_to', $this->id)->where('status', StockCountStatus::InProgress)->orderBy('id')->get();
        $damage = DamageReport::query()->where('created_by', $this->id)->where('status', ReturnStatus::Pending)->orderBy('id')->get();

        $returns = CustomerReturn::query()->where('created_by', $this->id)->where('status', ReturnStatus::Pending)->orderBy('id')->get();

        $agentReturns = AgentReturn::query()
            ->where('created_by', $this->id)
            ->whereIn('status', [AgentReturnStatus::Pending, AgentReturnStatus::InTransit])
            ->orderBy('id')
            ->get();

        $leaves = Leave::query()->where('user_id', $this->id)->where('status', LeaveStatus::Pending)->orderBy('id')->get();
        $tasksToDo = Task::query()->open()->where('assignee_id', $this->id)->count();
        $tasksGiven = Task::query()->open()->where('assigned_by', $this->id)->count();
        $toDecide = Leave::query()->where('approver_id', $this->id)->where('status', LeaveStatus::Pending)->count();

        return [
            'balance' => app(BalanceLines::class)->of(
                DB::query()->fromSub(Balances::query(), 's')
                    ->whereIn('s.location_id', Location::query()->ofUser($this->id)->select('id'))
                    ->where(fn ($any) => $any->where('quantity', '!=', 0)->orWhere('in_transit_out', '!=', 0)->orWhere('held_for_damage', '!=', 0))
                    ->orderBy('item_id')->orderBy('expiry_date')->orderBy('batch_id')
                    ->get(),
            ),
            // Requests between departments have no table yet.
            'last_sync_at' => $device?->last_sync_at,
            'open_tasks_assigned_to' => $tasksToDo,
            'open_tasks_assigned_by' => $tasksGiven,
            'open_requests' => 0,
            'unpaid_deliveries_value' => $this->agent_id === null ? null : Money::of((string) Delivery::query()->open()->where('agent_id', $this->agent_id)->sum('estimated_value')),
            'pending_documents' => [
                ...$incoming
                    ->map(fn (Transfer $transfer): array => ['type' => 'transfer', 'id' => $transfer->id, 'status' => $transfer->status->value])
                    ->all(),
                ...$withdrawals
                    ->map(fn (WithdrawRequest $withdrawal): array => ['type' => 'withdraw_request', 'id' => $withdrawal->id, 'status' => $withdrawal->status->value])
                    ->all(),
                ...$counts
                    ->map(fn (StockCount $count): array => ['type' => 'stock_count', 'id' => $count->id, 'status' => $count->status->value])
                    ->all(),
                ...$damage
                    ->map(fn (DamageReport $report): array => ['type' => 'damage_report', 'id' => $report->id, 'status' => $report->status->value])
                    ->all(),
                ...$returns
                    ->map(fn (CustomerReturn $return): array => ['type' => 'customer_return', 'id' => $return->id, 'status' => $return->status->value])
                    ->all(),
                ...$agentReturns
                    ->map(fn (AgentReturn $return): array => ['type' => 'agent_return', 'id' => $return->id, 'status' => $return->status->value])
                    ->all(),
                ...$leaves
                    ->map(fn (Leave $leave): array => ['type' => 'leave', 'id' => $leave->id, 'status' => $leave->status->value])
                    ->all(),
            ],
            'outcome' => [
                ...$device === null ? [] : [
                    ['what' => 'الجهاز المربوط: '.($device->name ?? $device->identifier), 'goes_to' => 'يُفك ربطه وتنتهي جلسته'],
                ],
                ...$incoming
                    ->map(fn (Transfer $transfer): array => ['what' => 'صرف بالطريق: '.$transfer->reference(), 'goes_to' => 'يبقى بالطريق، ويلغيه اللوجستي إن لم يبقَ من يستلمه'])
                    ->all(),
                ...$withdrawals
                    ->map(fn (WithdrawRequest $withdrawal): array => ['what' => 'طلب سحب: '.$withdrawal->reference(), 'goes_to' => 'يبقى مطلوباً، ويؤكده اللوجستي عنه بالكمية التي استلمها'])
                    ->all(),
                ...$counts
                    ->map(fn (StockCount $count): array => ['what' => 'جرد قيد العدّ رقم '.$count->id, 'goes_to' => 'يبقى مفتوحاً، ويعدّه اللوجستي'])
                    ->all(),
                ...$damage
                    ->map(fn (DamageReport $report): array => ['what' => 'تقرير تالف: '.$report->reference(), 'goes_to' => 'يبقى بانتظار القرار'])
                    ->all(),
                ...$returns
                    ->map(fn (CustomerReturn $return): array => ['what' => 'مرتجع صيدلية: '.$return->reference(), 'goes_to' => 'يبقى بانتظار القرار'])
                    ->all(),
                ...$agentReturns
                    ->map(fn (AgentReturn $return): array => [
                        'what' => 'إرجاع للمستودع: '.$return->reference(),
                        'goes_to' => $return->status === AgentReturnStatus::Pending ? 'يبقى بانتظار القرار' : 'يبقى بالطريق حتى يستلمه اللوجستي',
                    ])
                    ->all(),
                ...$leaves
                    ->map(fn (Leave $leave): array => ['what' => "إجازة من {$leave->from_date} إلى {$leave->to_date}", 'goes_to' => 'تبقى بانتظار القرار'])
                    ->all(),
                ...$tasksToDo === 0 ? [] : [['what' => "مهام مفتوحة مسندة إليه: {$tasksToDo}", 'goes_to' => 'تبقى بحالتها، ويعيد المُسند إسنادها']],
                ...$tasksGiven === 0 ? [] : [['what' => "مهام مفتوحة أسندها: {$tasksGiven}", 'goes_to' => 'ينتقل إسنادها لمديره المباشر، وإلا فللمدير التنفيذي']],
                ...$toDecide === 0 ? [] : [['what' => "إجازات بانتظار قراره: {$toDecide}", 'goes_to' => 'يقررها المدير التنفيذي']],
            ],
        ];
    }
}
