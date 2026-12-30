<?php

namespace App\Support;

use App\Auth\DataScope;
use App\Enums\CloseSource;
use App\Enums\SettingGroup;
use App\Models\AttendanceSession;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The work days that representatives worked, of those that are over.
 */
final readonly class WorkedDays
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * A day may hold several sessions: it counts once and its hours add up, as
     * for `App\Jobs\FlagAttendance`. The length of a day that the system closed
     * is not known, so that one is never short.
     *
     * @param  ?User  $viewer  Null for every representative.
     * @param  ?int  $repId  One representative only.
     * @param  ?int  $governorateId  Only those who cover it.
     * @return array<int, array{present: int, full: int, short: int, auto_closed: int}> By the representative's id.
     */
    public function byRep(?User $viewer, string $from, string $to, ?int $repId = null, ?int $governorateId = null): array
    {
        $requiredMinutes = (int) Setting::valuesOf(SettingGroup::General)['workday_hours'] * 60;
        $sessions = AttendanceSession::query()
            ->whereIn('work_date', $this->workDays($from, $to))
            ->when($repId !== null, fn (Builder $query) => $query->where('attendance_sessions.rep_id', $repId))
            ->when($governorateId !== null, fn (Builder $query) => $query->whereHas('rep.governorates', fn (Builder $governorates) => $governorates->whereKey($governorateId)))
            ->groupBy('rep_id', 'work_date')
            ->selectRaw(
                'rep_id, work_date, MAX(close_source <=> ?) AS auto_closed, MAX(ended_at IS NULL) AS still_open, SUM(TIMESTAMPDIFF(MINUTE, started_at, ended_at)) AS minutes',
                [CloseSource::Auto->value],
            );

        if ($viewer !== null) {
            DataScope::of($viewer)->limitByRep($sessions, 'attendance_sessions.rep_id');
        }

        return DB::query()->fromSub($sessions, 'worked_days')
            ->groupBy('rep_id')
            ->selectRaw(
                'rep_id, COUNT(*) AS present, SUM(auto_closed = 0 AND still_open = 0 AND minutes >= ?) AS full_days, SUM(auto_closed = 0 AND still_open = 0 AND minutes < ?) AS short, SUM(auto_closed) AS auto_closed',
                [$requiredMinutes, $requiredMinutes],
            )
            ->get()
            ->mapWithKeys(fn (object $rep): array => [(int) $rep->rep_id => [
                'present' => (int) $rep->present,
                'full' => (int) $rep->full_days,
                'short' => (int) $rep->short,
                'auto_closed' => (int) $rep->auto_closed,
            ]])
            ->all();
    }

    /**
     * The calendar decides, as for the absences, and not what a session
     * recorded: a holiday may be added on its own day, after work began.
     *
     * @return list<string> Y-m-d
     */
    private function workDays(string $from, string $to): array
    {
        $days = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to && $day->toDateString() < $this->calendar->today(); $day = $day->addDay()) {
            if (! $this->calendar->isDayOff($day->toDateString())) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }
}
