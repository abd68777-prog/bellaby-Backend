<?php

namespace App\Alerts;

use App\Enums\NotificationType;

/**
 * A daily check for records that need someone's attention: batches near expiry,
 * overdue tasks, legal documents that end soon. List the class in
 * config/alerts.php.
 */
interface ScheduledAlert
{
    public function type(): NotificationType;

    /**
     * Everything that is due now, including what was already announced: nobody
     * is told twice.
     *
     * @return iterable<DueAlert>
     */
    public function due(): iterable;
}
