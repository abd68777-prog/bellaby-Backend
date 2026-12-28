<?php

namespace App\Support\PendingDecisions;

use App\Enums\DeviceChangeRequestStatus;
use App\Enums\PendingDecisionKind;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends PendingDecisionSource<DeviceChangeRequest>
 */
final class DeviceChangeDecisions extends PendingDecisionSource
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::DeviceChange;
    }

    public function permission(): string
    {
        return 'devices.manage';
    }

    public function screen(): string
    {
        return 'I06';
    }

    protected function waitingSinceColumn(): string
    {
        return 'created_at';
    }

    protected function waitingFor(User $user): Builder
    {
        return DeviceChangeRequest::query()->with('user')->where('status', DeviceChangeRequestStatus::Pending);
    }

    protected function describe(Model $record): array
    {
        return [
            'title' => $this->kind()->label().': '.$record->user->name,
            'requested_by' => $record->user,
            'meta' => ['new_device_name' => $record->device_name],
            // 24 work hours, once the holidays are known (BE-11).
            'due_at' => null,
        ];
    }
}
