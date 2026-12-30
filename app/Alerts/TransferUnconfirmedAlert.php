<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Models\Transfer;
use App\Models\User;

/**
 * Transfers on their way for too long, told to those who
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
        $senders = User::permission('transfers.create')->whereNull('deactivated_at')->get();
        $transfers = Transfer::query()
            ->unconfirmed()
            ->with(['toLocation.user', 'toLocation.agent']);

        foreach ($transfers->lazyById() as $transfer) {
            yield new DueAlert($transfer->id, "{$transfer->reference()}: {$transfer->toLocation->displayName()}", $senders);
        }
    }
}
