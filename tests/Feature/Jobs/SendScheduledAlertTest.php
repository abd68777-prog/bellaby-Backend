<?php

namespace Tests\Feature\Jobs;

use App\Alerts\DueAlert;
use App\Enums\NotificationType;
use App\Jobs\SendScheduledAlert;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use RuntimeException;
use Tests\Fixtures\ExpiringBatchesAlert;
use Tests\TestCase;

class SendScheduledAlertTest extends TestCase
{
    use RefreshDatabase;

    private function runAlert(DueAlert ...$due): void
    {
        $alert = new ExpiringBatchesAlert;
        $alert->due = array_values($due);
        $this->app->instance(ExpiringBatchesAlert::class, $alert);

        SendScheduledAlert::dispatchSync(ExpiringBatchesAlert::class);
    }

    public function test_every_recipient_is_notified_of_every_due_record(): void
    {
        Notification::fake();
        [$first, $second] = User::factory()->count(2)->create()->all();

        $this->runAlert(new DueAlert(5, 'دفعة 5', [$first, $second]), new DueAlert(6, 'دفعة 6', [$first]));

        Notification::assertSentToTimes($first, UserNotification::class, 2);
        Notification::assertSentToTimes($second, UserNotification::class, 1);
        Notification::assertSentTo($second, fn (UserNotification $notification): bool => $notification->type === NotificationType::ExpiryAlert
            && $notification->refId === 5
            && $notification->body === 'دفعة 5');
    }

    public function test_the_next_run_tells_only_who_was_not_told(): void
    {
        Notification::fake();
        [$first, $second] = User::factory()->count(2)->create()->all();

        $this->runAlert(new DueAlert(5, 'دفعة 5', [$first]));
        $this->runAlert(new DueAlert(5, 'دفعة 5', [$first, $second]));

        Notification::assertSentToTimes($first, UserNotification::class, 1);
        Notification::assertSentToTimes($second, UserNotification::class, 1);
    }

    public function test_a_new_occurrence_is_announced_again(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->runAlert(new DueAlert(5, 'مهمة', [$user], '2026-12-20'));
        $this->runAlert(new DueAlert(5, 'مهمة', [$user], '2026-12-21'));

        Notification::assertSentToTimes($user, UserNotification::class, 2);
    }

    public function test_an_alert_the_queue_did_not_take_is_sent_by_the_next_try(): void
    {
        $user = User::factory()->create();
        $dispatcher = $this->app->make(Dispatcher::class);
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('The queue is down.'));

        try {
            $this->runAlert(new DueAlert(5, 'دفعة 5', [$user]));
            $this->fail('The alert was sent.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('alert_deliveries', 0);
        }

        $this->app->instance(Dispatcher::class, $dispatcher);
        $this->runAlert(new DueAlert(5, 'دفعة 5', [$user]));

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_a_listed_alert_is_queued_every_day_at_8_in_damascus(): void
    {
        Queue::fake();
        config(['alerts.daily' => [ExpiringBatchesAlert::class]]);
        $schedule = new Schedule;
        $this->app->instance(Schedule::class, $schedule);
        ScheduleFacade::clearResolvedInstances();

        require base_path('routes/console.php');

        $events = array_values(array_filter($schedule->events(), fn ($event): bool => $event->description === 'alert:ExpiringBatchesAlert'));
        $this->assertCount(1, $events);
        $this->assertTrue($events[0]->onOneServer);

        $this->travelTo('2026-12-21 08:00:00');
        $this->assertFalse($events[0]->isDue($this->app));

        $this->travelTo('2026-12-21 05:00:00');
        $this->assertTrue($events[0]->isDue($this->app));

        $events[0]->run($this->app);
        Queue::assertPushed(SendScheduledAlert::class, fn (SendScheduledAlert $job): bool => $job->alertClass === ExpiringBatchesAlert::class);
    }
}
