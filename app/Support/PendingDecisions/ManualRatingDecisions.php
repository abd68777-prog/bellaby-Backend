<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Models\ManualRating;
use App\Models\MonthlyScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The employees whose month is over and who wait for the executive's rating.
 *
 * @extends PendingDecisionSource<MonthlyScore>
 */
final class ManualRatingDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::ManualRating;
    }

    public function permission(): string
    {
        return ManualRating::RATE;
    }

    public function screen(): string
    {
        return 'E08';
    }

    protected function waitingSinceColumn(): string
    {
        return 'created_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return MonthlyScore::query()->awaitingRating()->with('user');
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->user->name} · {$record->month}",
            // Nobody asked: the month is over.
            'requested_by' => null,
            'meta' => ['user_id' => $record->user_id, 'month' => $record->month],
            'due_at' => null,
        ];
    }
}
