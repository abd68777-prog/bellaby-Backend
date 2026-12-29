<?php

namespace Tests\Feature\Jobs;

use App\Jobs\CloseStaleSessions;
use App\Jobs\CloseStaleVisits;
use App\Jobs\FlagAttendance;
use App\Jobs\FlagPendingPhotos;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Tests\TestCase;

class ScheduledChecksTest extends TestCase
{
    public function test_the_checks_are_scheduled_on_one_server(): void
    {
        $schedule = new Schedule;
        $this->app->instance(Schedule::class, $schedule);
        ScheduleFacade::clearResolvedInstances();

        require base_path('routes/console.php');

        $events = collect($schedule->events())->keyBy(fn (Event $event): string => (string) $event->description);

        foreach ([CloseStaleVisits::class, CloseStaleSessions::class, FlagPendingPhotos::class] as $job) {
            $event = $events->get(class_basename($job));
            $this->assertSame(['0 * * * *', true], [$event?->expression, $event?->onOneServer]);
        }

        $attendance = $events->get(class_basename(FlagAttendance::class));
        $this->assertSame(['0 8 * * *', 'Asia/Damascus', true], [$attendance?->expression, $attendance?->timezone, $attendance?->onOneServer]);
    }
}
