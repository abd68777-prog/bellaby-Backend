<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Enums\SettingGroup;
use App\Enums\TransferStatus;
use App\Models\Setting;
use App\Models\Transfer;
use App\Models\User;

/**
 * Transfers on their way for longer than the setting allows, told to those who
 * send them.
 */
final readonly class TransferUnconfirmedAlert implements ScheduledAlert
{
    public function type(): NotificationType
    {
        return NotificationType::TransferUnconfirmed;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $hours = (int) Setting::valuesOf(SettingGroup::General)['transfer_unconfirmed_alert_hours'];
        $senders = User::permission('transfers.create')->whereNull('deactivated_at')->get();
        $transfers = Transfer::query()
            ->where('status', TransferStatus::InTransit)
            ->where('created_at', '<=', now()->subHours($hours))
            ->with(['toLocation.user', 'toLocation.agent']);

        foreach ($transfers->lazyById() as $transfer) {
            yield new DueAlert($transfer->id, "{$transfer->reference()}: {$transfer->toLocation->displayName()}", $senders);
        }
    }
}
