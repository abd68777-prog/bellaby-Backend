<?php

namespace App\Support\PendingDecisions;

use App\Enums\InvestigationStatus;
use App\Enums\PendingDecisionKind;
use App\Models\Investigation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<Investigation>
 */
final class InvestigationDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::Investigation;
    }

    public function permission(): string
    {
        return Investigation::DECIDE;
    }

    public function screen(): string
    {
        return 'S15';
    }

    protected function waitingSinceColumn(): string
    {
        return 'status_changed_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return Investigation::query()->visibleTo($user)->where('status', InvestigationStatus::AwaitingDecision)->with('statusChanger');
    }

    protected function describe(Model $record): array
    {
        return [
            // The number alone: opening the file is logged, and this is not.
            'title' => "{$this->kind()->label()}: رقم {$record->id}",
            'requested_by' => $record->statusChanger,
            'meta' => [],
            'due_at' => null,
        ];
    }
}
