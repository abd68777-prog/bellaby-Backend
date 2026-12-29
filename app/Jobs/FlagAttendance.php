<?php

namespace App\Jobs;

use App\Actions\RaiseFlag;
use App\Actions\Sync\ProcessSyncPush;
use App\Enums\CloseSource;
use App\Enums\DayStatus;
use App\Enums\FlagRefType;
use App\Enums\FlagType;
use App\Enums\LeaveStatus;
use App\Enums\SettingGroup;
use App\Enums\UserType;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Models\Leave;
use App\Models\Setting;
use App\Models\User;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Flags the work days a representative missed or cut short. It looks at the last
 * few, so that a run that was missed loses none and a phone that syncs late can
 * still take back what was flagged.
 */
class FlagAttendance implements ShouldQueue
{
    use Queueable;

    private const int WORK_DAYS = 3;

    public int $tries = 3;

    public int $backoff = 60;

    public function handle(BusinessCalendar $calendar, RaiseFlag $flags): void
    {
        $required = (int) Setting::valuesOf(SettingGroup::General)['workday_hours'] * 60;

        foreach ($this->days($calendar) as $date) {
            User::query()
                ->where('type', UserType::Rep)
                ->whereNull('deactivated_at')
                // An account made during a day did not miss it.
                ->where('created_at', '<', $calendar->startOfDay($date))
                ->whereNotIn('id', Leave::query()
                    ->where('status', LeaveStatus::Approved)
                    ->where('from_date', '<=', $date)
                    ->where('to_date', '>=', $date)
                    ->select('user_id'))
                // One whose phone is sending right now waits for the next run:
                // the day may be on its way.
                // Nothing is returned: `false` would end the walk at that one.
                ->eachById(function (User $rep) use ($date, $required, $flags): void {
                    ProcessSyncPush::lockOf($rep)->get(
                        fn () => DB::transaction(fn () => $this->check($rep, $date, $required, $flags)),
                    );
                });
        }
    }

    /**
     * The last work days before today.
     *
     * @return list<string> Y-m-d, the oldest first.
     */
    private function days(BusinessCalendar $calendar): array
    {
        $days = [];

        for ($day = CarbonImmutable::parse($calendar->today())->subDay(); count($days) < self::WORK_DAYS; $day = $day->subDay()) {
            if (! $calendar->isDayOff($day->toDateString())) {
                array_unshift($days, $day->toDateString());
            }
        }

        return $days;
    }

    private function check(User $rep, string $date, int $required, RaiseFlag $flags): void
    {
        $sessions = AttendanceSession::query()
            ->where(['rep_id' => $rep->id, 'work_date' => $date])
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();
        $details = fn (DayStatus $kind, int $minutes): array => [
            'work_date' => $date,
            'kind' => $kind->value,
            'duration_minutes' => $minutes,
            'required_minutes' => $required,
        ];
        $first = $sessions->first();

        if ($first === null) {
            $flags->handle($rep, FlagType::Attendance, FlagRefType::User, $rep->id, $details(DayStatus::Absent, 0), $date);

            return;
        }

        // A day still open, or one the system closed, says nothing of its length.
        if ($sessions->contains(fn (AttendanceSession $session): bool => $session->ended_at === null || $session->close_source === CloseSource::Auto)) {
            return;
        }

        $minutes = (int) $sessions->sum(fn (AttendanceSession $session): int => (int) $session->durationMinutes());
        // One for the day, whichever of its sessions carries it.
        $raised = Flag::query()
            ->where(['type' => FlagType::Attendance, 'ref_type' => FlagRefType::AttendanceSession])
            ->whereIn('ref_id', $sessions->modelKeys());

        if ($minutes >= $required) {
            Flag::autoClear($raised);
        } elseif ($raised->doesntExist()) {
            $flags->handle($rep, FlagType::Attendance, FlagRefType::AttendanceSession, $first->id, $details(DayStatus::ShortDay, $minutes));
        }
    }
}
