<?php

namespace Tests\Feature\Alerts;

use App\Alerts\ExpiryAlert;
use App\Alerts\LowStockAlert;
use App\Alerts\ScheduledAlert;
use App\Alerts\TransferUnconfirmedAlert;
use App\Enums\StockMovementKind;
use App\Enums\SystemRole;
use App\Enums\TransferStatus;
use App\Jobs\SendScheduledAlert;
use App\Models\Item;
use App\Models\Location;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * What logistics and the agents are told of each morning.
 */
class StockAlertNotificationsTest extends StockTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_a_transfer_not_confirmed_in_time_is_told_once(): void
    {
        $transfer = fn (Location $to, string $sentAt, TransferStatus $status = TransferStatus::InTransit): Transfer => Transfer::query()->forceCreate([
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $to->id,
            'status' => $status,
            'created_by' => $this->logistics->id,
            'created_at' => $sentAt,
        ]);
        $late = $transfer($this->bag, '2027-03-08 09:00:00');
        $transfer($this->store, '2027-03-08 09:00:01');
        $transfer($this->store, '2027-03-01 09:00:00', TransferStatus::Received);
        $left = User::factory()->withRole(SystemRole::Logistics)->create(['deactivated_at' => now()]);

        $this->runTwice(TransferUnconfirmedAlert::class);

        $this->assertSame([[$late->id, "{$late->reference()}: سامر"]], $this->toldTo($this->logistics));
        Notification::assertNotSentTo([$left, $this->rep, $this->agentUser], UserNotification::class);
    }

    public function test_stock_near_its_expiry_is_told_to_who_looks_after_it(): void
    {
        $inWarehouse = $this->batch('مستودع', '2027-03-08');
        $inBag = $this->sample('شنطة', '2027-04-01');
        $inStore = $this->batch('وكيل', '2027-05-08');
        $inBoth = $this->batch('مشترك', '2027-05-09');
        $far = $this->batch('بعيد', '2027-05-10');
        $gone = $this->batch('نفد', '2027-03-20');

        foreach ([[$inWarehouse, $this->warehouse], [$inBag, $this->bag], [$inStore, $this->store], [$inBoth, $this->store], [$inBoth, $this->warehouse], [$far, $this->warehouse], [$gone, $this->store]] as [$batch, $place]) {
            $this->receive($batch, $place, 2);
        }

        $this->move($gone, $this->store, null, 2, StockMovementKind::Damage);

        $this->runTwice(ExpiryAlert::class);

        $this->assertSame([$inWarehouse->id, $inBag->id, $inBoth->id], array_column($this->toldTo($this->logistics), 0));
        $this->assertSame([[$inStore->id, 'وكيل — وكيل-2027-05-08: 2027-05-08'], [$inBoth->id, 'مشترك — مشترك-2027-05-09: 2027-05-09']], $this->toldTo($this->agentUser));
        Notification::assertNotSentTo($this->rep, UserNotification::class);
    }

    public function test_an_item_is_told_each_time_it_falls_under_its_minimum(): void
    {
        $item = Item::factory()->create(['name' => 'حليب', 'min_stock' => 10]);
        $batch = $this->batch('حليب', item: $item);
        $this->receive($batch, $this->warehouse, 20, '2027-03-01 08:00:00');
        $this->runTwice(LowStockAlert::class);
        $this->assertSame([], $this->toldTo($this->logistics));

        $this->move($batch, $this->warehouse, null, 15, StockMovementKind::Damage, '2027-03-09 08:00:00');
        $this->runTwice(LowStockAlert::class);
        $this->travel(1)->days();
        $this->runTwice(LowStockAlert::class);
        $this->assertSame([[$item->id, 'حليب: 5 / 10']], $this->toldTo($this->logistics));

        $this->receive($batch, $this->warehouse, 20);
        $this->travel(1)->days();
        $this->move($batch, $this->warehouse, null, 17, StockMovementKind::Damage);
        $this->runTwice(LowStockAlert::class);
        $this->assertSame([$item->id, 'حليب: 8 / 10'], $this->toldTo($this->logistics)[1]);
        Notification::assertNotSentTo([$this->agentUser, $this->rep], UserNotification::class);
    }

    public function test_they_run_daily(): void
    {
        $this->assertSame([], array_diff([TransferUnconfirmedAlert::class, ExpiryAlert::class, LowStockAlert::class], config()->array('alerts.daily')));
    }

    /**
     * Twice, as after a failure.
     *
     * @param  class-string<ScheduledAlert>  $alert
     */
    private function runTwice(string $alert): void
    {
        app()->call([new SendScheduledAlert($alert), 'handle']);
        app()->call([new SendScheduledAlert($alert), 'handle']);
    }

    /**
     * @return list<array{?int, string}>
     */
    private function toldTo(User $user): array
    {
        return Notification::sent($user, UserNotification::class)->map(fn (UserNotification $sent): array => [$sent->refId, $sent->body])->values()->all();
    }
}
