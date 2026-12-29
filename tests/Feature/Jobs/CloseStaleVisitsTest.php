<?php

namespace Tests\Feature\Jobs;

use App\Enums\VisitEndSource;
use App\Enums\VisitVerification;
use App\Jobs\CloseStaleVisits;
use App\Models\Flag;
use App\Models\StockMovement;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Notification;

class CloseStaleVisitsTest extends ScheduledChecksTestCase
{
    public function test_a_visit_left_open_for_a_day_is_ended_once_and_takes_nothing_from_the_bag(): void
    {
        $visit = $this->visit($this->day('2027-03-09 06:00:00'), '2027-03-09 07:00:00');
        VisitItem::factory()->for($visit)->create(['quantity' => 4]);

        $this->travelTo('2027-03-10 06:59:00');
        CloseStaleVisits::dispatchSync();
        $this->assertNull($visit->refresh()->ended_at);

        $this->travelTo('2027-03-10 07:00:00');
        CloseStaleVisits::dispatchSync();
        CloseStaleVisits::dispatchSync();

        $visit->refresh();
        $this->assertSame(
            ['2027-03-09 09:00:00', VisitEndSource::AutoServer, VisitVerification::Flagged],
            [$visit->ended_at?->toDateTimeString(), $visit->end_source, $visit->verification_status],
        );
        $this->assertSame([['AUTO_CLOSED', 'OPEN', 'visit']], $this->flags());
        $this->assertEquals(['source' => 'AUTO_SERVER', 'hours' => 24], Flag::query()->sole()->details);
        $this->assertSame(0, StockMovement::query()->count());
        Notification::assertSentToTimes($this->monitor, UserNotification::class, 1);
    }

    public function test_only_what_the_app_sent_is_ended(): void
    {
        $visit = Visit::factory()->for($this->rep, 'rep')->create(['started_at' => '2027-03-01 07:00:00']);

        CloseStaleVisits::dispatchSync();

        $this->assertNull($visit->refresh()->ended_at);
    }
}
