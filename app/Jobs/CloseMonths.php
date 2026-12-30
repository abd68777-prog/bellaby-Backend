<?php

namespace App\Jobs;

use App\Actions\CloseMonth;
use App\Support\Scoring\MonthRoster;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Notes who is rated for each month that is over, and closes those that are
 * ready, in their order: none is closed while the one before it is open.
 */
class CloseMonths implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(MonthRoster $roster, CloseMonth $closeMonth): void
    {
        $months = $roster->monthsToClose();

        // All of them first: the roles are those of today only until they change.
        foreach ($months as $month) {
            $roster->keep($month);
        }

        foreach ($months as $month) {
            if (! $closeMonth->handle($month)) {
                return;
            }
        }
    }
}
