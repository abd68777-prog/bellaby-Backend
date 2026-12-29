<?php

namespace Tests\Feature\Alerts;

use App\Alerts\DailyReportRatingDueAlert;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Jobs\SendScheduledAlert;
use App\Models\AttendanceSession;
use App\Models\DailyReport;
use App\Models\Governorate;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DailyReportRatingDueAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_near_their_rating_deadline_are_told_to_who_rates_them(): void
    {
        // Wednesday 12:00 in Damascus.
        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        [$aleppo, $homs] = Governorate::factory()->count(2)->create();
        $rep = User::factory()->rep()->create(['name' => 'سامر']);
        $rep->governorates()->attach($aleppo);
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $supervisor->governorates()->attach($aleppo);
        $elsewhere = User::factory()->withRole(SystemRole::Supervisor)->create();
        $elsewhere->governorates()->attach($homs);
        $report = function (string $receivedAt, array $attributes = []) use ($rep): DailyReport {
            $session = AttendanceSession::factory()->closed()->create(['rep_id' => $rep->id, 'started_at' => $receivedAt]);

            return DailyReport::factory()->create(['attendance_session_id' => $session->id, 'received_at' => $receivedAt, ...$attributes]);
        };
        $due = $report('2027-03-10 08:00:00');
        // Ran out a few hours ago, and no run told of it.
        $justLate = $report('2027-03-09 03:00:00');
        $report('2027-03-07 09:00:00');
        $report('2027-03-09 12:00:00', ['rated_at' => now(), 'rating_score' => '80']);

        app()->call([new SendScheduledAlert(DailyReportRatingDueAlert::class), 'handle']);
        app()->call([new SendScheduledAlert(DailyReportRatingDueAlert::class), 'handle']);

        $told = Notification::sent($supervisor, UserNotification::class);
        $this->assertSame([$justLate->id, $due->id], $told->map(fn (UserNotification $sent): ?int => $sent->refId)->all());
        $this->assertSame(NotificationType::DailyReportRatingDue, $told->first()?->type);
        $this->assertSame('سامر — 2027-03-10', $told->last()?->body);
        Notification::assertNotSentTo($elsewhere, UserNotification::class);
        Notification::assertNotSentTo($rep, UserNotification::class);
    }

    public function test_it_runs_daily(): void
    {
        $this->assertContains(DailyReportRatingDueAlert::class, config()->array('alerts.daily'));
    }
}
