<?php

namespace App\Support\PendingDecisions;

use App\Enums\LeaveStatus;
use App\Enums\PendingDecisionKind;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<Leave>
 */
final class LeaveDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::Leave;
    }

    public function permission(): string
    {
        return Leave::DECIDE;
    }

    public function screen(): string
    {
        return 'G18';
    }

    protected function waitingSinceColumn(): string
    {
        return 'created_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return Leave::query()
            ->decidableBy($user)
            ->with('employee')
            ->where('status', LeaveStatus::Pending)
            ->where('user_id', '!=', $user->id);
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => "{$this->kind()->label()}: {$record->employee->name}",
            'requested_by' => $record->employee,
            'meta' => ['from' => $record->from_date, 'to' => $record->to_date],
            'due_at' => null,
        ];
    }
}
