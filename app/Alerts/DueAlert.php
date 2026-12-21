<?php

namespace App\Alerts;

use App\Models\User;

/**
 * One record to announce, and to whom.
 */
final readonly class DueAlert
{
    /**
     * @param  iterable<User>  $recipients
     * @param  string  $occurrence  Announced once for each value: leave it to announce a record once ever, or give a date to repeat it.
     */
    public function __construct(
        public int $refId,
        public string $body,
        public iterable $recipients,
        public string $occurrence = 'once',
    ) {}
}
