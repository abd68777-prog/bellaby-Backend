<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Enums\StockCountStatus;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<StockCount>
 */
final class StockCountDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::StockCount;
    }

    public function permission(): string
    {
        return 'stock_counts.approve';
    }

    public function screen(): string
    {
        return 'W16';
    }

    protected function waitingSinceColumn(): string
    {
        return 'submitted_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return StockCount::query()
            ->with(['location.user', 'location.agent', 'submitter'])
            ->withLineCounts()
            ->where('status', StockCountStatus::Submitted)
            // A delegate may not decide on their own count.
            ->unless($user->holdsPermissionTo($this->permission()), fn (Builder $counts) => $counts
                ->where('created_by', '!=', $user->id)
                ->where(fn (Builder $others) => $others->whereNull('assigned_to')->orWhere('assigned_to', '!=', $user->id)));
    }

    protected function describe(Model $record): array
    {
        $place = $record->location->displayName();

        return [
            'title' => $this->kind()->label().': '.$place,
            'requested_by' => $record->submitter,
            'meta' => ['location' => $place, 'differences_count' => $record->differences_count],
            'due_at' => null,
        ];
    }
}
