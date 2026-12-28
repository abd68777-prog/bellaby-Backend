<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Actions\StockLedger;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Models\Item;
use App\Models\StockDiscrepancy;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The expiry alerts, the items under their minimum and the differences.
 */
class StockAlertsTest extends StockTestCase
{
    private const string EXPIRY = '/api/v1/stock/expiry-alerts';

    private const string LOW = '/api/v1/stock/low-stock';

    private const string DISCREPANCIES = '/api/v1/stock/discrepancies';

    public function test_a_guest_receives_a_401_and_who_may_not_see_them_a_403(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());

        foreach ([self::EXPIRY, self::LOW, self::DISCREPANCIES] as $url) {
            $this->getJson($url)->assertForbidden();
        }

        Auth::forgetGuards();

        foreach ([self::EXPIRY, self::LOW, self::DISCREPANCIES] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
    }

    public function test_stock_near_or_past_its_expiry_is_alerted_within_the_days_of_the_settings(): void
    {
        $expired = $this->batch('منتهي', '2027-03-08');
        $near = $this->batch('قريب', '2027-05-09');
        $far = $this->batch('بعيد', '2027-05-10');
        $gone = $this->batch('نفد', '2027-03-20');

        foreach ([$expired, $near, $far, $gone] as $batch) {
            $this->receive($batch, $this->warehouse, 2);
        }

        $this->move($gone, $this->warehouse, null, 2, StockMovementKind::Damage);
        $this->receive($near, $this->store, 1);

        $this->getJson(self::EXPIRY)->assertOk()
            ->assertJsonPath('data.*.days_to_expiry', [-2, 60, 60])
            ->assertJsonPath('data.0.batch.id', $expired->id);
        $this->getJson(self::EXPIRY.'?within_days=61')->assertOk()->assertJsonCount(4, 'data');

        $this->signIn($this->agentUser);
        $this->getJson(self::EXPIRY)->assertOk()->assertJsonPath('data.*.location.type', ['AGENT']);
    }

    public function test_an_item_under_its_minimum_is_listed_since_the_day_it_fell(): void
    {
        $item = Item::factory()->create(['name' => 'أ', 'min_stock' => 10]);
        $never = Item::factory()->create(['name' => 'ب', 'min_stock' => 1]);
        Item::factory()->create(['min_stock' => null]);
        $batch = $this->batch('أ', item: $item);
        $this->receive($batch, $this->warehouse, 20, '2027-03-01 08:00:00');
        $this->move($batch, $this->warehouse, null, 15, StockMovementKind::Damage, '2027-03-03 08:00:00');
        // Stock elsewhere does not count.
        $this->receive($batch, $this->store, 50);

        $this->getJson(self::LOW)->assertOk()
            ->assertJsonPath('data.*.item.id', [$item->id, $never->id])
            ->assertJsonPath('data.0.warehouse_quantity', 5)
            ->assertJsonPath('data.0.since', '2027-03-03')
            ->assertJsonPath('data.1.warehouse_quantity', 0)
            ->assertJsonPath('data.1.since', '2027-03-10');
    }

    public function test_stock_on_hold_counts_as_gone_until_released(): void
    {
        $item = Item::factory()->create(['min_stock' => 10]);
        $batch = $this->batch('أ', item: $item);
        $this->receive($batch, $this->warehouse, 12, '2027-03-01 08:00:00');
        app(StockLedger::class)->hold($this->warehouse, $batch, 5, StockHoldKind::InTransit, StockMovementRefType::Transfer, 3);

        $this->getJson(self::LOW)->assertOk()->assertJsonPath('data.0.warehouse_quantity', 7)->assertJsonPath('data.0.since', '2027-03-10');
    }

    public function test_monitoring_sees_every_difference_and_an_agentless_supervisor_the_warehouses_only(): void
    {
        $batch = $this->batch('حليب');
        StockDiscrepancy::factory()->create(['location_id' => $this->warehouse->id, 'item_id' => $batch->item_id, 'batch_id' => $batch->id]);
        $this->travel(1)->hours();
        StockDiscrepancy::factory()->create(['location_id' => $this->store->id, 'item_id' => $batch->item_id]);

        $this->signIn(User::factory()->withRole(SystemRole::Monitoring)->create());
        $this->getJson(self::DISCREPANCIES)->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.batch', null)
            ->assertJsonPath('data.1.expected', 10);
        $this->getJson(self::DISCREPANCIES."?location_id={$this->store->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::DISCREPANCIES.'?from=2027-03-11')->assertOk()->assertJsonCount(0, 'data');

        $this->signIn(User::factory()->withRole(SystemRole::Supervisor)->create());
        $this->getJson(self::DISCREPANCIES)->assertOk()->assertJsonPath('data.*.location.type', ['WAREHOUSE']);
    }
}
