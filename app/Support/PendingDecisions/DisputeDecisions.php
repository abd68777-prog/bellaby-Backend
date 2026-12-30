<?php

namespace App\Support\PendingDecisions;

use App\Enums\DisputeStatus;
use App\Enums\PendingDecisionKind;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<Dispute>
 */
final class DisputeDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::Dispute;
    }

    public function permission(): string
    {
        return Dispute::DECIDE;
    }

    public function screen(): string
    {
        return 'I21';
    }

    protected function waitingSinceColumn(): string
    {
        return 'recommended_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return Dispute::query()->where('status', DisputeStatus::AwaitingDecision)->with('statusChanger');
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
