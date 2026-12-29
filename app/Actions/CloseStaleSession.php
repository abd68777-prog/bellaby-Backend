<?php

namespace App\Actions;

use App\Enums\CloseSource;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\VisitEndSource;
use App\Models\AttendanceSession;
use App\Support\BusinessCalendar;

/**
 * Closes a day that was not ended on its own date, at the last thing done in it.
 */
final readonly class CloseStaleSession
{
    public function __construct(
        private BusinessCalendar $calendar,
        private RaiseFlag $flags,
    ) {}

    /**
     * @param  AttendanceSession  $session  An open one of a past day, locked in a transaction.
     */
    public function handle(AttendanceSession $session): void
    {
        $session->update(['ended_at' => $session->lastActivityAt($this->calendar), 'close_source' => CloseSource::Auto]);

        $this->flags->handle($session->rep, FlagType::AutoClosed, FlagRefType::AttendanceSession, $session->id, [
            'source' => VisitEndSource::AutoServer->value,
            'hours' => (int) $session->started_at->diffInHours($this->calendar->endOfDay($session->work_date)),
        ]);
    }
}
