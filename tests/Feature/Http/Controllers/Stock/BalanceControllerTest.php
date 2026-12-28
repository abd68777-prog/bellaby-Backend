<?php

namespace Tests\Feature\Http\Controllers\Stock;

use App\Actions\StockLedger;
use App\Enums\StockHoldKind;
use App\Enums\StockMovementKind;
use App\Enums\StockMovementRefType;
use App\Enums\SystemRole;
use App\Models\Governorate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

class BalanceControllerTest extends StockTestCase
{
    private const string URL = '/api/v1/stock/balances';

    public function test_a_guest_receives_a_401_and_who_holds_no_stock_permission_a_403(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());
        $this->getJson(self::URL)->assertForbidden();

        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_the_quantity_is_what_is_left_after_both_holds(): void
    {
        $batch = $this->batch('حليب');
        $this->receive($batch, $this->warehouse, 20);
        $ledger = app(StockLedger::class);
        $ledger->hold($this->warehouse, $batch, 5, StockHoldKind::InTransit, StockMovementRefType::Transfer, 1);
        $ledger->hold($this->warehouse, $batch, 2, StockHoldKind::Damage, StockMovementRefType::DamageReport, 1);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.quantity', 13)
            ->assertJsonPath('data.0.in_transit_out', 5)
            ->assertJsonPath('data.0.held_for_damage', 2)
            ->assertJsonPath('data.0.is_low', null)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_the_lines_are_ordered_filtered_and_grouped_by_item(): void
    {
        $late = $this->batch('ب', '2028-06-01');
        $soon = $this->batch('ب', '2027-06-01', $late->item);
        $first = $this->batch('أ');
        $this->receive($late, $this->warehouse, 1);
        $this->receive($soon, $this->warehouse, 2);
        $this->receive($first, $this->warehouse, 3);
        $this->receive($first, $this->store, 4);
        $this->move($first, $this->store, null, 4, StockMovementKind::Delivery);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.quantity', [3, 2, 1]);
        $this->getJson(self::URL.'?include_zero=true')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson(self::URL.'?group_by=item')->assertOk()
            ->assertJsonPath('data.*.quantity', [3, 3])
            ->assertJsonPath('data.1.batch', null);
        $this->getJson(self::URL.'?q=2028-06')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL."?item_id={$first->item_id}&location_type=WAREHOUSE")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL."?batch_id={$soon->id}")->assertOk()->assertJsonPath('data.0.quantity', 2);
        $this->getJson(self::URL.'?per_page=2&page=2')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('data.*.quantity', [1]);
    }

    public function test_a_past_moment_counts_what_had_happened_by_then_even_if_it_arrived_later(): void
    {
        $batch = $this->batch('حليب');
        $this->receive($batch, $this->warehouse, 10, '2027-03-01 08:00:00');
        $this->move($batch, $this->warehouse, null, 4, StockMovementKind::Damage);
        // Sent late by a device: it happened before the moment asked about.
        $this->move($batch, $this->warehouse, null, 1, StockMovementKind::Damage, '2027-03-02 08:00:00');

        $this->getJson(self::URL.'?at=2027-03-05T00:00:00Z')->assertOk()->assertJsonPath('data.0.quantity', 9);
        $this->getJson(self::URL.'?at=2027-02-01T00:00:00Z')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.quantity', 5);
    }

    public function test_a_receipt_synced_late_releases_the_hold_at_the_time_it_happened(): void
    {
        $batch = $this->batch('حليب');
        $this->receive($batch, $this->warehouse, 10, '2027-03-01 08:00:00');
        $ledger = app(StockLedger::class);
        $this->travelTo('2027-03-10 08:00:00');
        $ledger->hold($this->warehouse, $batch, 4, StockHoldKind::InTransit, StockMovementRefType::Transfer, 5);

        // Confirmed on the device at 10:00, sent to the server at 14:00.
        $this->travelTo('2027-03-10 14:00:00');
        $confirmed = CarbonImmutable::parse('2027-03-10 10:00:00');
        $ledger->release(StockMovementRefType::Transfer, 5, $confirmed);
        $this->move($batch, $this->warehouse, $this->store, 4, at: (string) $confirmed);

        $this->getJson(self::URL."?location_id={$this->warehouse->id}&at=2027-03-10T12:00:00Z")->assertOk()
            ->assertJsonPath('data.0.quantity', 6)
            ->assertJsonPath('data.0.in_transit_out', 0);
        $this->getJson(self::URL."?location_id={$this->warehouse->id}&at=2027-03-10T09:00:00Z")->assertOk()
            ->assertJsonPath('data.0.quantity', 6)
            ->assertJsonPath('data.0.in_transit_out', 4);
    }

    public function test_an_account_shows_its_place_and_what_it_holds_before_it_is_deactivated(): void
    {
        $sample = $this->sample('عينة');
        $this->receive($sample, $this->bag, 4);
        $this->receive($this->batch('حليب'), $this->store, 2);
        $this->signIn(User::factory()->withRole(SystemRole::It)->create());

        $this->getJson("/api/v1/users/{$this->rep->id}")->assertOk()->assertJsonPath('data.location_id', $this->bag->id);
        $this->getJson("/api/v1/users/{$this->agentUser->id}")->assertOk()->assertJsonPath('data.location_id', $this->store->id);

        $ids = fn (string $query): array => $this->getJson('/api/v1/users?'.$query)->assertOk()->json('data.*.location_id');
        $this->assertContains($this->bag->id, $ids('include=location'));
        $this->assertContains($this->store->id, $ids('include=location'));
        $this->assertSame([null], array_values(array_unique($ids(''))));

        $this->getJson("/api/v1/users/{$this->rep->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.balance.0.quantity', 4)
            ->assertJsonPath('data.balance.0.location.id', $this->bag->id);
        $this->getJson("/api/v1/users/{$this->agentUser->id}/deactivation-preview")->assertOk()->assertJsonPath('data.balance.0.quantity', 2);
    }

    public function test_an_agent_sees_their_store_and_a_scientific_manager_the_representatives_only(): void
    {
        $product = $this->batch('حليب');
        $sample = $this->sample('عينة');
        $this->receive($product, $this->warehouse, 10);
        $this->receive($product, $this->store, 3);
        $this->receive($sample, $this->bag, 4);

        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.quantity', [3]);
        $this->getJson(self::URL."?location_id={$this->warehouse->id}")->assertOk()->assertJsonCount(0, 'data');

        $this->signIn(User::factory()->withRole(SystemRole::ScientificManager)->create());
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.location.type', ['REP']);
    }

    public function test_a_supervisor_sees_the_warehouses_and_the_representatives_of_their_governorates(): void
    {
        $governorate = Governorate::factory()->create();
        $this->rep->governorates()->attach($governorate);
        $other = User::factory()->rep()->create()->stockLocation()->sole();
        $sample = $this->sample('عينة');
        $this->receive($sample, $this->warehouse, 1);
        $this->receive($sample, $this->bag, 2);
        $this->receive($sample, $other, 3);
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $supervisor->governorates()->attach($governorate);

        $this->signIn($supervisor);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.quantity', [2, 1]);
    }

    public function test_a_representatives_samples_tell_when_low_and_what_was_given_this_month(): void
    {
        $sample = $this->sample('عينة');
        $this->receive($sample, $this->bag, 30);
        $this->move($sample, $this->bag, null, 5, StockMovementKind::VisitDistribution, '2027-02-10 09:00:00');
        $given = $this->move($sample, $this->bag, null, 12, StockMovementKind::VisitDistribution);
        $rejected = $this->move($sample, $this->bag, null, 4, StockMovementKind::VisitDistribution);
        app(StockLedger::class)->move($sample, null, $this->bag, 4, StockMovementKind::Reversal, StockMovementRefType::Visit, 1, $this->logistics, reversesId: $rejected->id);
        $url = self::URL."?user_id={$this->rep->id}";
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.0.quantity', 13)
            ->assertJsonPath('data.0.is_low', false)
            ->assertJsonPath('data.0.distributed_this_month', null);
        $this->getJson($url.'&include=distributed_month')->assertOk()->assertJsonPath('data.0.distributed_this_month', $given->quantity);
        $this->getJson($url.'&include=distributed_month&group_by=item')->assertOk()->assertJsonPath('data.0.distributed_this_month', 12);

        $this->move($sample, $this->bag, null, 3, StockMovementKind::Withdraw);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.is_low', true);
    }

    public function test_the_queries_do_not_grow_with_the_lines(): void
    {
        foreach (['أ', 'ب', 'ج'] as $name) {
            $this->receive($this->batch($name), $this->warehouse, 1);
        }

        $this->getJson(self::URL);

        // Count, rows, places, items, batches and the settings; a warehouse has no holder.
        $this->expectsDatabaseQueryCount(6);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_wrong_input_receives_a_422(): void
    {
        // The contract names no 422 for the list.
        $this->withoutContractCheck();
        $this->getJson(self::URL.'?group_by=x&at=yesterday-ish&location_type=NONE')->assertUnprocessable()->assertJsonValidationErrors(['group_by', 'at', 'location_type']);
    }
}
