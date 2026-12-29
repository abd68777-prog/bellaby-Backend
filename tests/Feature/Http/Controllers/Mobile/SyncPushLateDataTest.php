<?php

namespace Tests\Feature\Http\Controllers\Mobile;

use App\Enums\CloseSource;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\VisitEndSource;
use App\Enums\VisitVerification;
use App\Jobs\CloseStaleSessions;
use App\Jobs\CloseStaleVisits;
use App\Jobs\FlagAttendance;
use App\Models\AttendanceSession;
use App\Models\Flag;
use App\Models\Visit;

/**
 * What the phone sends after the server, hearing nothing, has acted.
 */
class SyncPushLateDataTest extends SyncPushTestCase
{
    public function test_the_phones_end_replaces_the_servers_and_only_then_takes_from_the_bag(): void
    {
        $serum = $this->sample('serum');
        $this->receive($serum, $this->bag, 10);
        $running = $this->visit($this->startedDay(), $this->point(), [
            'samples' => [['item_id' => $serum->item_id, 'batch_id' => $serum->id, 'quantity' => 4]],
        ]);
        $this->pushOne('visits', $running);
        $this->travelTo('2027-03-11 08:00:00');
        CloseStaleVisits::dispatchSync();
        $this->assertSame(10, $this->inBag($serum));

        $ended = [...$running, 'ended_at' => '2027-03-10T07:25:00Z', 'next_action' => 'عرض جديد'];
        $result = $this->pushOne('visits', $ended);

        $this->assertSame(['UPDATED', []], [$result['status'], $result['flags']]);
        $visit = Visit::query()->sole();
        $this->assertSame(
            ['2027-03-10 07:25:00', VisitEndSource::Manual, 'عرض جديد', VisitVerification::Ok],
            [$visit->ended_at?->toDateTimeString(), $visit->end_source, $visit->next_action, $visit->verification_status],
        );
        $this->assertSame(FlagStatus::AutoCleared, Flag::query()->sole()->status);
        $this->assertSame(6, $this->inBag($serum));

        $this->assertSame('DUPLICATE', $this->pushOne('visits', $ended)['status']);
        $this->assertSame(6, $this->inBag($serum));
    }

    public function test_a_visit_the_phone_had_also_closed_itself_keeps_its_flag(): void
    {
        $running = $this->visit($this->startedDay(), $this->point());
        $this->pushOne('visits', $running);
        $this->travelTo('2027-03-11 08:00:00');
        CloseStaleVisits::dispatchSync();

        $result = $this->pushOne('visits', [...$running, 'ended_at' => '2027-03-10T09:00:00Z', 'end_source' => 'AUTO_DEVICE']);

        $this->assertSame(['AUTO_CLOSED'], $result['flags']);
        $flag = Flag::query()->sole();
        $this->assertSame([FlagStatus::Open, 'AUTO_DEVICE'], [$flag->status, $flag->details['source']]);
        $this->assertSame(VisitVerification::Flagged, Visit::query()->sole()->verification_status);
    }

    public function test_a_late_end_leaves_flagged_a_visit_with_something_else_to_answer(): void
    {
        $running = $this->visit($this->startedDay(), $this->point(), ['start_location' => $this->location(33.5238)]);
        $this->pushOne('visits', $running);
        $this->travelTo('2027-03-11 08:00:00');
        CloseStaleVisits::dispatchSync();

        $result = $this->pushOne('visits', [...$running, 'ended_at' => '2027-03-10T07:25:00Z']);

        $this->assertSame(['OUT_OF_RANGE'], $result['flags']);
        $this->assertSame(VisitVerification::Flagged, Visit::query()->sole()->verification_status);
    }

    public function test_a_visit_arriving_after_its_day_was_closed_moves_the_end_of_the_day(): void
    {
        $session = $this->startedDay();
        $this->travelTo('2027-03-11 08:00:00');
        CloseStaleSessions::dispatchSync();

        $this->pushOne('visits', $this->visit($session, $this->point(), ['ended_at' => '2027-03-10T07:30:00Z']));

        $day = AttendanceSession::query()->sole();
        $this->assertSame(['2027-03-10 07:30:00', CloseSource::Auto], [$day->ended_at?->toDateTimeString(), $day->close_source]);
    }

    public function test_a_report_written_on_the_day_ends_it_after_all(): void
    {
        $session = $this->startedDay();
        $this->travelTo('2027-03-11 08:00:00');
        CloseStaleSessions::dispatchSync();

        $this->pushOne('daily_reports', $this->report($session, ['submitted_at_device' => '2027-03-10T13:00:00Z']));

        $day = AttendanceSession::query()->sole();
        $this->assertSame(['2027-03-10 13:00:00', CloseSource::Manual], [$day->ended_at?->toDateTimeString(), $day->close_source]);
        $this->assertSame([[FlagType::AutoClosed, FlagStatus::AutoCleared]], Flag::query()->get()->map(fn (Flag $flag): array => [$flag->type, $flag->status])->all());
    }

    public function test_a_report_written_the_next_day_does_not_end_a_day_still_open(): void
    {
        $this->travelTo('2027-03-11 08:00:00');
        $start = $this->start();

        $results = $this->pushed([
            'attendance_starts' => [$start],
            'visits' => [$this->visit($start['client_uuid'], $this->point(), ['ended_at' => '2027-03-10T07:30:00Z'])],
            'daily_reports' => [$this->report($start['client_uuid'], ['submitted_at_device' => '2027-03-11T06:00:00Z'])],
        ]);

        $this->assertSame(['CREATED', ['AUTO_CLOSED']], [$results[2]['status'], $results[2]['flags']]);
        $day = AttendanceSession::query()->sole();
        $this->assertSame(['2027-03-10 07:30:00', CloseSource::Auto], [$day->ended_at?->toDateTimeString(), $day->close_source]);
        $this->assertSame([FlagType::AutoClosed], Flag::query()->get()->map->type->all());
    }

    public function test_a_day_sent_late_takes_back_its_absence_alone(): void
    {
        $this->rep->forceFill(['created_at' => '2027-03-01 09:00:00'])->save();
        $this->travelTo('2027-03-11 05:00:00');
        FlagAttendance::dispatchSync();

        $this->pushOne('attendance_starts', $this->start());

        $this->assertSame(
            ['2027-03-08' => 'OPEN', '2027-03-09' => 'OPEN', '2027-03-10' => 'AUTO_CLEARED'],
            Flag::query()->orderBy('occurrence')->get()->mapWithKeys(fn (Flag $flag): array => [$flag->occurrence => $flag->status->value])->all(),
        );
    }
}
