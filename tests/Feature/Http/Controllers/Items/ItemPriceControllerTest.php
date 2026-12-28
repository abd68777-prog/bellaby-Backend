<?php

namespace Tests\Feature\Http\Controllers\Items;

use App\Enums\AuditAction;
use App\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\UnitCost;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ItemPriceControllerTest extends TestCase
{
    use RefreshDatabase;

    private Item $product;

    protected function setUp(): void
    {
        parent::setUp();

        // 22:00 UTC is already 2027-03-10 in Damascus.
        $this->travelTo('2027-03-09 22:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(SystemRole::Executive)->create(), 'clerk');
        $this->product = Item::factory()->create();
    }

    private function url(?Item $item = null, string $kind = 'prices'): string
    {
        return '/api/v1/items/'.($item ?? $this->product)->id.'/'.$kind;
    }

    public function test_only_prices_manage_changes_them_with_a_401_or_a_403(): void
    {
        $price = ItemPrice::factory()->create(['item_id' => $this->product->id, 'starts_on' => '2027-04-01']);
        $input = ['amount' => '1.00', 'starts_on' => '2027-05-01'];
        $this->actingAs(User::factory()->withRole(SystemRole::It)->create(), 'clerk');

        $this->getJson($this->url())->assertForbidden();
        $this->getJson($this->url(kind: 'unit-costs'))->assertForbidden();
        $this->postJson($this->url(), $input)->assertForbidden();
        $this->postJson($this->url(kind: 'unit-costs'), $input)->assertForbidden();
        $this->deleteJson($this->url()."/{$price->id}")->assertForbidden();

        Auth::forgetGuards();
        $this->getJson($this->url())->assertUnauthorized();
        $this->postJson($this->url(), $input)->assertUnauthorized();
        $this->deleteJson($this->url()."/{$price->id}")->assertUnauthorized();
    }

    public function test_a_price_is_added_with_a_201_and_logged(): void
    {
        $this->postJson($this->url(), ['amount' => '15.00', 'starts_on' => '2027-03-10'])->assertCreated()
            ->assertJsonPath('data.amount', '15.00')
            ->assertJsonPath('data.ends_on', null);

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::ItemPriceCreate, $log->action);
        $this->assertSame('2027-03-10', $log->after['starts_on'] ?? null);
        // Monitoring reads the log and may not see sale prices.
        $this->assertArrayNotHasKey('amount', $log->after ?? []);
    }

    public function test_each_period_ends_the_day_before_the_next_one(): void
    {
        foreach (['2027-05-01' => null, '2027-03-10' => '2027-04-30', '2027-04-01' => '2027-04-30'] as $startsOn => $endsOn) {
            $this->postJson($this->url(), ['amount' => '1.00', 'starts_on' => $startsOn])->assertCreated()->assertJsonPath('data.ends_on', $endsOn);
        }

        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.*.starts_on', ['2027-05-01', '2027-04-01', '2027-03-10'])
            ->assertJsonPath('data.*.ends_on', [null, '2027-04-30', '2027-03-31']);
    }

    public function test_a_past_day_receives_a_422_price_in_past(): void
    {
        // Yesterday in Damascus, today still in UTC.
        $this->postJson($this->url(), ['amount' => '1.00', 'starts_on' => '2027-03-09'])->assertUnprocessable()
            ->assertJsonPath('code', 'price_in_past')
            ->assertJsonValidationErrors('starts_on');
    }

    public function test_a_day_that_has_a_price_and_wrong_input_receive_a_422(): void
    {
        ItemPrice::factory()->create(['item_id' => $this->product->id, 'starts_on' => '2027-04-01']);

        $this->postJson($this->url(), ['amount' => '1.00', 'starts_on' => '2027-04-01'])->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->postJson($this->url(), ['amount' => '-1.00', 'starts_on' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['amount', 'starts_on']);
        $this->assertSame(1, ItemPrice::query()->count());
    }

    public function test_the_wrong_item_type_receives_a_422_wrong_item_type(): void
    {
        $sample = Item::factory()->sample()->create();
        $input = ['amount' => '1.00', 'starts_on' => '2027-04-01'];

        $this->postJson($this->url($sample), $input)->assertUnprocessable()->assertJsonPath('code', 'wrong_item_type');
        $this->postJson($this->url(kind: 'unit-costs'), $input)->assertUnprocessable()->assertJsonPath('code', 'wrong_item_type');
    }

    public function test_an_inactive_product_receives_a_409_item_inactive(): void
    {
        $this->product->update(['is_active' => false]);

        // The contract names no 409 here, only in the description.
        $this->withoutContractCheck();
        $this->postJson($this->url(), ['amount' => '1.00', 'starts_on' => '2027-04-01'])->assertConflict()->assertJsonPath('code', 'item_inactive');
    }

    public function test_a_unit_cost_is_added_and_kept_apart_from_the_prices(): void
    {
        $sample = Item::factory()->sample()->create();

        $this->postJson($this->url($sample, 'unit-costs'), ['amount' => '2.00', 'starts_on' => '2027-04-01'])->assertCreated();

        $this->getJson($this->url($sample, 'unit-costs'))->assertOk()->assertJsonPath('data.0.amount', '2.00');
        $this->getJson($this->url($sample))->assertOk()->assertJsonPath('data', []);
        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::UnitCostCreate, $log->action);
        $this->assertSame('2.00', $log->after['amount'] ?? null);
    }

    public function test_a_price_that_has_not_started_is_cancelled_with_a_204(): void
    {
        $price = ItemPrice::factory()->create(['item_id' => $this->product->id, 'starts_on' => '2027-03-11']);

        $this->deleteJson($this->url()."/{$price->id}")->assertNoContent();

        $this->assertModelMissing($price);
        $this->assertSame(AuditAction::ItemPriceCancel, AuditLog::query()->sole()->action);
    }

    public function test_a_price_that_has_started_receives_a_409(): void
    {
        $price = ItemPrice::factory()->create(['item_id' => $this->product->id, 'starts_on' => '2027-03-10']);

        $this->deleteJson($this->url()."/{$price->id}")->assertConflict()->assertJsonPath('code', 'price_already_started');
        $this->assertModelExists($price);
    }

    public function test_a_price_of_another_item_or_a_unit_cost_receives_a_404(): void
    {
        $price = ItemPrice::factory()->create(['starts_on' => '2027-04-01']);
        $cost = UnitCost::factory()->create(['starts_on' => '2027-04-01']);

        // The contract names no 404 for the cancellation.
        $this->withoutContractCheck();
        $this->deleteJson($this->url()."/{$price->id}")->assertNotFound();
        $this->deleteJson($this->url(Item::query()->findOrFail($cost->item_id))."/{$cost->id}")->assertNotFound();
        $this->assertModelExists($price);
        $this->assertModelExists($cost);
    }
}
