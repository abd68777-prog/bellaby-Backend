<?php

namespace App\Jobs;

use App\Actions\CloseStaleSession;
use App\Models\AttendanceSession;
use App\Support\BusinessCalendar;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Closes the days left open past midnight.
 */
class CloseStaleSessions implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(BusinessCalendar $calendar, CloseStaleSession $close): void
    {
        AttendanceSession::query()
            ->whereNull('ended_at')
            ->where('work_date', '<', $calendar->today())
            ->eachById(fn (AttendanceSession $session) => DB::transaction(function () use ($session, $close): void {
                $locked = AttendanceSession::query()->lockForUpdate()->findOrFail($session->id);

                // A report may have ended it meanwhile.
                if ($locked->ended_at === null) {
                    $close->handle($locked);
                }
            }));
    }
}
