<?php

namespace App\Support\PendingDecisions;

use App\Enums\PendingDecisionKind;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<SecurityEvent>
 */
final class SecurityEventDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::SecurityEvent;
    }

    public function permission(): string
    {
        return 'security.manage';
    }

    public function screen(): string
    {
        return 'I07';
    }

    protected function waitingSinceColumn(): string
    {
        return 'occurred_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return SecurityEvent::query()->whereNull('handled_at');
    }

    protected function describe(Model $record): array
    {
        $attemptedBy = $record->email ?? $record->phone;

        return [
            'title' => implode(': ', array_filter([$this->kind()->label(), $attemptedBy])),
            'requested_by' => null,
            'meta' => ['kind' => $record->kind],
            'due_at' => null,
        ];
    }
}
