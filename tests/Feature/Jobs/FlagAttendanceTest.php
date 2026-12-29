<?php

namespace Tests\Feature\Jobs;

use App\Actions\Sync\ProcessSyncPush;
use App\Enums\CloseSource;
use App\Enums\LeaveStatus;
use App\Jobs\FlagAttendance;
use App\Models\Flag;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Notification;

/**
 * The last three work days are Sunday 7 to Tuesday 9 March 2027.
 */
class FlagAttendanceTest extends ScheduledChecksTestCase
{
    public function test_each_missed_work_day_is_flagged_once(): void
    {
        FlagAttendance::dispatchSync();
        FlagAttendance::dispatchSync();

        $this->assertSame(['2027-03-07', '2027-03-08', '2027-03-09'], $this->missed());
        $flag = Flag::query()->orderBy('id')->firstOrFail();
        $this->assertSame(['ATTENDANCE', 'user', $this->rep->id], [$flag->type->value, $flag->ref_type->value, $flag->ref_id]);
        $this->assertEquals(['work_date' => '2027-03-07', 'kind' => 'ABSENT', 'duration_minutes' => 0, 'required_minutes' => 480], $flag->details);
        Notification::assertSentToTimes($this->monitor, UserNotification::class, 3);
    }

    public function test_fridays_and_holidays_are_not_missed(): void
    {
        Holiday::factory()->create(['date' => '2027-03-11']);
        $this->travelTo('2027-03-14 05:00:00');

        FlagAttendance::dispatchSync();

        // Saturday, then Wednesday and Tuesday before the holiday and the Friday.
        $this->assertSame(['2027-03-09', '2027-03-10', '2027-03-13'], $this->missed());
    }

    public function test_an_approved_leave_excuses_and_a_waiting_one_does_not(): void
    {
        Leave::factory()->create(['user_id' => $this->rep->id, 'from_date' => '2027-03-07', 'to_date' => '2027-03-08', 'status' => LeaveStatus::Approved]);
        Leave::factory()->create(['user_id' => $this->rep->id, 'from_date' => '2027-03-09', 'to_date' => '2027-03-09']);

        FlagAttendance::dispatchSync();

        $this->assertSame(['2027-03-09'], $this->missed());
    }

    public function test_only_active_representatives_are_judged_from_their_first_full_day(): void
    {
        $this->rep->forceFill(['deactivated_at' => '2027-03-08 09:00:00'])->save();
        $this->travelTo('2027-03-08 09:00:00');
        $new = User::factory()->rep()->create();
        $this->travelTo('2027-03-10 09:00:00');

        FlagAttendance::dispatchSync();

        $this->assertSame(['2027-03-09'], $this->missed());
        $this->assertSame([$new->id], Flag::query()->pluck('ref_id')->all());
    }

    public function test_a_short_day_is_flagged_by_its_total(): void
    {
        $first = $this->ended('2027-03-09 06:00:00', '2027-03-09 09:00:00');
        $this->ended('2027-03-09 10:00:00', '2027-03-09 12:00:00');
        $this->ended('2027-03-07 06:00:00', '2027-03-07 14:00:00');
        $this->ended('2027-03-08 06:00:00', '2027-03-08 10:00:00');
        $this->ended('2027-03-08 11:00:00', '2027-03-08 15:00:00');

        FlagAttendance::dispatchSync();
        FlagAttendance::dispatchSync();

        $this->assertSame([['ATTENDANCE', 'OPEN', 'attendance_session']], $this->flags());
        $flag = Flag::query()->sole();
        $this->assertSame($first, $flag->ref_id);
        $this->assertEquals(['work_date' => '2027-03-09', 'kind' => 'SHORT_DAY', 'duration_minutes' => 300, 'required_minutes' => 480], $flag->details);
    }

    public function test_a_short_day_completed_by_a_late_sync_is_taken_back(): void
    {
        $this->ended('2027-03-09 06:00:00', '2027-03-09 09:00:00');
        FlagAttendance::dispatchSync();

        $this->ended('2027-03-09 10:00:00', '2027-03-09 15:00:00');
        FlagAttendance::dispatchSync();

        $this->assertContains(['ATTENDANCE', 'AUTO_CLEARED', 'attendance_session'], $this->flags());
    }

    public function test_a_day_the_system_closed_is_not_called_short(): void
    {
        $this->day('2027-03-09 06:00:00', ['ended_at' => '2027-03-09 07:00:00', 'close_source' => CloseSource::Auto]);

        FlagAttendance::dispatchSync();

        $this->assertSame(['2027-03-07', '2027-03-08'], $this->missed());
        $this->assertCount(2, $this->flags());
    }

    public function test_a_representative_whose_phone_is_sending_waits_for_the_next_run_alone(): void
    {
        // Made after: a walk that stopped at the first would not reach them.
        $this->travelTo('2027-03-01 09:00:00');
        $other = User::factory()->rep()->create();
        $this->travelTo('2027-03-10 09:00:00');
        $lock = ProcessSyncPush::lockOf($this->rep);
        $lock->get();

        FlagAttendance::dispatchSync();
        $this->assertSame([$other->id, $other->id, $other->id], Flag::query()->pluck('ref_id')->all());

        $lock->release();
        FlagAttendance::dispatchSync();
        $this->assertCount(6, $this->missed());
    }

    /**
     * @return int The id of the session.
     */
    private function ended(string $from, string $to): int
    {
        return $this->day($from, ['ended_at' => $to, 'close_source' => CloseSource::Manual])->id;
    }

    /**
     * @return list<string> The days flagged as missed, in order.
     */
    private function missed(): array
    {
        return array_values(Flag::query()->where('ref_type', 'user')->orderBy('occurrence')->pluck('occurrence')->all());
    }
}
