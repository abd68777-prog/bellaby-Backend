<?php

namespace Tests\Feature\Alerts;

use App\Alerts\FlagDueSoonAlert;
use App\Enums\FlagStatus;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Jobs\SendScheduledAlert;
use App\Models\Flag;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FlagDueSoonAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_flags_near_their_deadline_are_told_once_to_who_handles_them(): void
    {
        // Thursday 8:00 in Damascus: 24 work hours end on Saturday at 8:00.
        $this->travelTo('2027-03-11 05:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $handler = User::factory()->withRole(SystemRole::Monitoring)->create();
        $left = User::factory()->withRole(SystemRole::Monitoring)->create(['deactivated_at' => now()]);
        $follower = User::factory()->withRole(SystemRole::Executive)->create();
        $rep = User::factory()->rep()->create(['name' => 'سامر']);
        $flag = fn (?string $dueAt, FlagStatus $status = FlagStatus::Open): Flag => Flag::factory()->create(['subject_user_id' => $rep->id, 'due_at' => $dueAt, 'status' => $status]);
        $late = $flag('2027-03-08 09:00:00');
        $soon = $flag('2027-03-13 05:00:00');
        $flag('2027-03-13 05:00:01');
        $flag(null, FlagStatus::Cleared);

        app()->call([new SendScheduledAlert(FlagDueSoonAlert::class), 'handle']);
        app()->call([new SendScheduledAlert(FlagDueSoonAlert::class), 'handle']);

        $told = Notification::sent($handler, UserNotification::class);
        $this->assertSame([$late->id, $soon->id], $told->map(fn (UserNotification $sent): ?int => $sent->refId)->all());
        $this->assertSame([NotificationType::FlagDueSoon, 'موقع مزوَّر: سامر'], [$told->first()?->type, $told->first()?->body]);
        Notification::assertNotSentTo([$left, $follower, $rep], UserNotification::class);
    }

    public function test_it_runs_daily(): void
    {
        $this->assertContains(FlagDueSoonAlert::class, config()->array('alerts.daily'));
    }
}
