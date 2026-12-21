<?php

namespace Tests\Fixtures;

use App\Alerts\DueAlert;
use App\Alerts\ScheduledAlert;
use App\Enums\NotificationType;

/**
 * Announces whatever a test puts in it.
 */
class ExpiringBatchesAlert implements ScheduledAlert
{
    /** @var list<DueAlert> */
    public array $due = [];

    public function type(): NotificationType
    {
        return NotificationType::ExpiryAlert;
    }

    public function due(): iterable
    {
        return $this->due;
    }
}
