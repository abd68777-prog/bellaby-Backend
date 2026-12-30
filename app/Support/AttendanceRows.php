<?php

namespace App\Support;

use App\Auth\DataScope;
use App\Enums\UserType;
use App\Models\AttendanceSession;
use App\Models\Leave;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * The rows of the attendance list: the sessions, and, when asked, the work days
 * on which a representative had none. The two are paged together.
 */
final readonly class AttendanceRows
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * The newest day first, then by the representative's name.
     *
     * @param  Builder<AttendanceSession>  $sessions  Filtered and in the viewer's scope.
     * @param  ?QueryBuilder  $absences  From `absences()`.
     * @return LengthAwarePaginator<int, \stdClass> Each with `session_id` (null for an absence), `rep_id` and `work_date`.
     */
    public function paginate(Builder $sessions, ?QueryBuilder $absences, int $perPage): LengthAwarePaginator
    {
        $rows = $sessions
            ->join('users', 'users.id', '=', 'attendance_sessions.rep_id')
            ->select(['attendance_sessions.id as session_id', 'attendance_sessions.rep_id', 'attendance_sessions.work_date', 'attendance_sessions.started_at', 'users.name as rep_name'])
            ->toBase();

        if ($absences !== null) {
            $rows->unionAll($absences);
        }

        return DB::query()
            ->fromSub($rows, 'attendance_rows')
            ->orderByDesc('work_date')
            ->orderBy('rep_name')
            ->orderBy('rep_id')
            ->orderBy('started_at')
            ->orderBy('session_id')
            ->paginate($perPage);
    }

    /**
     * The work days gone by between two dates on which a representative in the
     * viewer's scope was expected and did not work: they had an account when
     * the day began, it was not closed before the day was over, and they were
     * on no approved leave. Null when the period holds no such day.
     *
     * @param  ?User  $viewer  Null for every representative.
     * @param  ?int  $repId  One representative only.
     * @param  ?int  $governorateId  Only those who cover it.
     */
    public function absences(?User $viewer, string $from, string $to, ?int $repId = null, ?int $governorateId = null): ?QueryBuilder
    {
        return $this->unworkedDays($viewer, $from, $to, $repId, $governorateId)
            ?->whereNotExists($this->leaveOfTheDay())
            ->toBase();
    }

    /**
     * The same days, but those an approved leave excuses.
     */
    public function leaveDays(User $viewer, string $from, string $to): ?QueryBuilder
    {
        return $this->unworkedDays($viewer, $from, $to)
            ?->whereExists($this->leaveOfTheDay())
            ->toBase();
    }

    private function leaveOfTheDay(): QueryBuilder
    {
        return Leave::query()->approvedOn(new Expression('days.work_date'))->whereColumn('leaves.user_id', 'users.id')->toBase();
    }

    /**
     * The work days on which a representative was expected and did not work,
     * on leave or not.
     *
     * @return ?Builder<User>
     */
    private function unworkedDays(?User $viewer, string $from, string $to, ?int $repId = null, ?int $governorateId = null): ?Builder
    {
        $days = $this->workDays($from, $to);

        if ($days === []) {
            return null;
        }

        $calendarDays = DB::query()->fromRaw(
            "JSON_TABLE(?, '$[*]' COLUMNS (work_date DATE PATH '$.date', starts_at DATETIME PATH '$.starts_at', ends_at DATETIME PATH '$.ends_at')) AS listed_days",
            [json_encode($days, JSON_THROW_ON_ERROR)],
        );

        $query = User::query()
            ->joinSub($calendarDays, 'days', fn ($join) => $join->on('users.created_at', '<', 'days.starts_at'))
            ->where('users.type', UserType::Rep)
            ->where(fn (Builder $open) => $open->whereNull('users.deactivated_at')->orWhereColumn('users.deactivated_at', '>=', 'days.ends_at'))
            // Whatever the filters show of the sessions, any one of them counts.
            ->whereNotExists(fn (QueryBuilder $worked) => $worked->from('attendance_sessions')
                ->whereColumn('attendance_sessions.rep_id', 'users.id')
                ->whereColumn('attendance_sessions.work_date', 'days.work_date'))
            ->when($repId !== null, fn (Builder $query) => $query->where('users.id', $repId))
            ->when($governorateId !== null, fn (Builder $query) => $query->whereHas('governorates', fn (Builder $governorates) => $governorates->whereKey($governorateId)))
            ->selectRaw('NULL AS session_id, users.id AS rep_id, days.work_date, NULL AS started_at, users.name AS rep_name');

        if ($viewer !== null) {
            DataScope::of($viewer)->limitByRep($query, 'users.id');
        }

        return $query;
    }

    /**
     * The work days of a period that are over, each with its instants.
     *
     * @return list<array{date: string, starts_at: string, ends_at: string}>
     */
    private function workDays(string $from, string $to): array
    {
        $firstAccount = User::query()->where('type', UserType::Rep)->min('created_at');

        if ($firstAccount === null) {
            return [];
        }

        // Nobody was absent before there was anybody, and today is not over.
        $first = max($from, $this->calendar->dateOf(CarbonImmutable::parse($firstAccount)));
        $last = min($to, CarbonImmutable::parse($this->calendar->today())->subDay()->toDateString());
        $days = [];

        for ($day = CarbonImmutable::parse($first); $day->toDateString() <= $last; $day = $day->addDay()) {
            $date = $day->toDateString();

            if (! $this->calendar->isDayOff($date)) {
                $days[] = [
                    'date' => $date,
                    'starts_at' => $this->calendar->startOfDay($date)->format('Y-m-d H:i:s'),
                    'ends_at' => $this->calendar->endOfDay($date)->format('Y-m-d H:i:s'),
                ];
            }
        }

        return $days;
    }
}
