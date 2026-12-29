<?php

namespace Tests\Feature\Alerts;

use App\Alerts\PaymentDueSoonAlert;
use App\Alerts\PaymentDueTodayAlert;
use App\Alerts\PaymentOverdueAlert;
use App\Enums\DeliveryStatus;
use App\Enums\SystemRole;
use App\Jobs\SendScheduledAlert;
use App\Models\Delivery;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_point_of_a_payment_date_is_announced_once(): void
    {
        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        $soon = Delivery::factory()->create(['expected_payment_date' => '2027-03-13']);
        $today = Delivery::factory()->create(['expected_payment_date' => '2027-03-10']);
        $late = Delivery::factory()->create(['expected_payment_date' => '2027-03-09', 'status' => DeliveryStatus::ApprovalPending]);
        Delivery::factory()->create(['expected_payment_date' => '2027-03-14']);
        Delivery::factory()->create(['expected_payment_date' => '2027-03-09', 'status' => DeliveryStatus::Paid]);
        $agents = fn (Delivery $delivery): User => User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => $delivery->agent_id]);
        [$soonAgent, $todayAgent, $lateAgent] = [$agents($soon), $agents($today), $agents($late)];
        $sales = User::factory()->withRole(SystemRole::SalesManager)->create();

        foreach ([PaymentDueSoonAlert::class, PaymentDueTodayAlert::class, PaymentOverdueAlert::class] as $alert) {
            app()->call([new SendScheduledAlert($alert), 'handle']);
            app()->call([new SendScheduledAlert($alert), 'handle']);
        }

        foreach ([$soonAgent, $todayAgent, $lateAgent, $sales] as $user) {
            Notification::assertSentToTimes($user, UserNotification::class, 1);
        }
    }

    public function test_the_payment_alerts_run_daily(): void
    {
        $alerts = [PaymentDueSoonAlert::class, PaymentDueTodayAlert::class, PaymentOverdueAlert::class];

        $this->assertSame($alerts, array_values(array_intersect(config()->array('alerts.daily'), $alerts)));
    }
}
