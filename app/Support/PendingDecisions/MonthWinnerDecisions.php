<?php

namespace App\Support\PendingDecisions;

use App\Enums\MonthWinnerKind;
use App\Enums\PendingDecisionKind;
use App\Models\MonthWinner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The employees and customers of closed months that were not chosen yet.
 *
 * @extends PendingDecisionSource<MonthWinner>
 */
final class MonthWinnerDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::EmployeeOfMonth;
    }

    public function permission(): string
    {
        return MonthWinner::APPROVE;
    }

    public function screen(): string
    {
        return 'E09';
    }

    protected function waitingSinceColumn(): string
    {
        return 'created_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return MonthWinner::query()->whereNull('approved_at');
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => $record->kind === MonthWinnerKind::Customer
                ? "عميل الشهر · {$record->month}"
                : "{$this->kind()->label()}: {$record->comparison_group_name} · {$record->month}",
            // Nobody asked: the month was closed.
            'requested_by' => null,
            'meta' => ['month' => $record->month, 'kind' => $record->kind->value, 'group_id' => $record->comparison_group_id],
            'due_at' => null,
        ];
    }
}
