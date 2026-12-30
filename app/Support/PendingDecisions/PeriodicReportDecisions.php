<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Models\PeriodicReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<PeriodicReport>
 */
final class PeriodicReportDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::PeriodicReport;
    }

    public function permission(): string
    {
        return PeriodicReport::DECIDE;
    }

    public function screen(): string
    {
        return 'G14';
    }

    protected function waitingSinceColumn(): string
    {
        return 'status_changed_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return PeriodicReport::query()->awaitingDecisionOf($user)->with('author');
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->title()}",
            'requested_by' => $record->author,
            'meta' => ['department' => $record->department, 'kind' => $record->kind, 'period_start' => $record->period_start->toDateString(), 'period_end' => $record->period_end->toDateString()],
            'due_at' => null,
        ];
    }
}
