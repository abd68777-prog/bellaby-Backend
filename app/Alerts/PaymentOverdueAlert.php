<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The sales managers follow late debts too.
 */
final class PaymentOverdueAlert extends PaymentAlert
{
    public function type(): NotificationType
    {
        return NotificationType::PaymentOverdue;
    }

    protected function limit(Builder $deliveries): void
    {
        /** @var Builder<Delivery> $deliveries */
        $deliveries->overdue();
    }

    protected function otherRecipients(): array
    {
        return array_values(User::role(SystemRole::SalesManager->value, config()->string('auth.defaults.guard'))->whereNull('deactivated_at')->get()->all());
    }
}
