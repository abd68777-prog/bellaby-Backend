<?php

namespace Tests\Feature\Jobs;

use App\Enums\CloseSource;
use App\Enums\VisitEndSource;
use App\Jobs\CloseStaleSessions;
use App\Models\Flag;

class CloseStaleSessionsTest extends ScheduledChecksTestCase
{
    public function test_a_day_is_closed_after_midnight_in_damascus(): void
    {
        $day = $this->day('2027-03-10 06:00:00');

        // Still Wednesday in Damascus.
        $this->travelTo('2027-03-10 20:59:00');
        CloseStaleSessions::dispatchSync();
        $this->assertNull($day->refresh()->ended_at);

        $this->travelTo('2027-03-10 21:00:00');
        CloseStaleSessions::dispatchSync();
        CloseStaleSessions::dispatchSync();

        // Nothing shows the representative at work after it began.
        $this->assertSame(['2027-03-10 06:00:00', CloseSource::Auto], [$day->refresh()->ended_at?->toDateTimeString(), $day->close_source]);
        $this->assertSame([['AUTO_CLOSED', 'OPEN', 'attendance_session']], $this->flags());
        $this->assertEquals(['source' => 'AUTO_SERVER', 'hours' => 15], Flag::query()->sole()->details);
    }

    public function test_a_day_ends_at_the_last_thing_done_in_it(): void
    {
        $day = $this->day('2027-03-09 06:00:00');
        $this->visit($day, '2027-03-09 07:00:00', ['ended_at' => '2027-03-09 07:30:00', 'end_source' => VisitEndSource::Manual]);
        // The end the server gave this one says nothing of the representative.
        $this->visit($day, '2027-03-09 09:00:00', ['ended_at' => '2027-03-09 11:00:00', 'end_source' => VisitEndSource::AutoServer]);

        CloseStaleSessions::dispatchSync();

        $this->assertSame('2027-03-09 09:00:00', $day->refresh()->ended_at?->toDateTimeString());
    }

    public function test_a_closed_day_is_left_as_it_is(): void
    {
        $day = $this->day('2027-03-09 06:00:00', ['ended_at' => '2027-03-09 14:00:00', 'close_source' => CloseSource::Manual]);

        CloseStaleSessions::dispatchSync();

        $this->assertSame(CloseSource::Manual, $day->refresh()->close_source);
        $this->assertSame([], $this->flags());
    }
}
