<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Enums\ReturnStatus;
use App\Models\DamageReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<DamageReport>
 */
final class DamageReportDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::DamageReport;
    }

    public function permission(): string
    {
        return 'returns.decide';
    }

    public function screen(): string
    {
        return 'M08';
    }

    protected function waitingSinceColumn(): string
    {
        return 'created_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return DamageReport::query()
            ->visibleTo($user)
            ->with(['location.user', 'location.agent', 'creator'])
            ->where('status', ReturnStatus::Pending)
            // A delegate may not decide on their own report.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $reports) => $reports->where('created_by', '!=', $user->id));
    }

    protected function describe(Model $record): array
    {
        $place = $record->location->displayName();

        return [
            'title' => $this->kind()->label().': '.$place,
            'requested_by' => $record->creator,
            'meta' => ['location' => $place, 'reference' => $record->reference()],
            'due_at' => null,
        ];
    }
}
