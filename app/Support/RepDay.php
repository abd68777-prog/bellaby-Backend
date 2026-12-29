<?php

namespace App\Support;

use App\Enums\CloseSource;
use App\Enums\DayState;
use App\Http\Resources\AttendanceSessionResource;
use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a representative's today stands, for the home screen and the sync.
 */
final readonly class RepDay
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * `today_session` is today's once it has ended; `unreported_session` is the
     * last day the system closed whose report never came.
     *
     * @return array{open_session: ?AttendanceSessionResource, today_session: ?AttendanceSessionResource, unreported_session: ?AttendanceSessionResource, day_state: DayState, today_report_submitted: bool}
     */
    public function of(User $rep): array
    {
        $today = $this->calendar->today();

        $open = $this->sessionsOf($rep)->whereNull('ended_at')->first();
        $ended = $this->sessionsOf($rep)->where('work_date', $today)->whereNotNull('ended_at')->first();
        $unreported = $this->sessionsOf($rep)->where('close_source', CloseSource::Auto)->whereDoesntHave('report')->first();

        return [
            'open_session' => $this->resource($open),
            'today_session' => $this->resource($ended),
            'unreported_session' => $this->resource($unreported),
            'day_state' => match (true) {
                $open !== null => DayState::Open,
                $ended !== null => DayState::Ended,
                $this->calendar->isDayOff($today) => DayState::Holiday,
                default => DayState::NotStarted,
            },
            'today_report_submitted' => $this->sessionsOf($rep)->where('work_date', $today)->whereHas('report')->exists(),
        ];
    }

    /**
     * The latest first.
     *
     * @return Builder<AttendanceSession>
     */
    private function sessionsOf(User $rep): Builder
    {
        return AttendanceSession::query()
            ->with(AttendanceSession::RELATIONS)
            ->where('rep_id', $rep->id)
            ->orderByDesc('started_at')
            ->orderByDesc('id');
    }

    private function resource(?AttendanceSession $session): ?AttendanceSessionResource
    {
        return $session === null ? null : new AttendanceSessionResource($session);
    }
}
