<?php

namespace Tests\Feature\Http\Controllers\Dashboards;

use App\Enums\BatchStatus;
use App\Enums\DeliveryStatus;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Enums\VisitVerification;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Governorate;
use App\Models\Item;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * Today is Wednesday 2027-03-10.
 */
class CoverageTest extends StockTestCase
{
    private const string URL = '/api/v1/dashboard/coverage';

    private Governorate $aleppo;

    private Governorate $homs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aleppo = Governorate::factory()->create(['name' => 'حلب']);
        $this->homs = Governorate::factory()->create(['name' => 'حمص']);
        $this->agentUser->agent?->governorates()->attach($this->aleppo);
        $this->signIn(User::factory()->withRole(SystemRole::SalesManager)->create());
    }

    public function test_the_executive_and_the_two_managers_open_it(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();

        foreach ([SystemRole::Accounting, SystemRole::Supervisor, SystemRole::Agent] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $this->getJson(self::URL)->assertForbidden();
        }

        foreach ([SystemRole::Executive, SystemRole::SalesManager, SystemRole::ScientificManager] as $role) {
            $this->signIn(User::factory()->withRole($role)->create());
            $this->getJson(self::URL)->assertOk();
        }
    }

    public function test_it_takes_a_month_that_has_begun(): void
    {
        $this->getJson(self::URL.'?month=03')->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson(self::URL.'?month=2027-04')->assertUnprocessable()->assertJsonPath('code', 'month_in_future');
    }

    public function test_every_governorate_has_a_line_and_the_totals_divide_the_sums(): void
    {
        $points = VisitPoint::factory()->count(3)->create(['governorate_id' => $this->aleppo->id]);
        $inHoms = VisitPoint::factory()->create(['governorate_id' => $this->homs->id]);
        // Neither point is a customer's, and a sales manager may not see the visits.
        $this->visit($points[0]);
        $this->visit($points[1], ['verification_status' => VisitVerification::Rejected]);
        $this->visit($inHoms);
        $returning = $this->customer($this->aleppo, '2027-01-05 09:00:00');
        $this->delivery($returning, '300.00', ['expected_payment_date' => '2027-03-20', 'status' => DeliveryStatus::Paid]);
        $this->delivery($this->customer($this->aleppo, '2027-03-02 09:00:00'), '100.00', ['expected_payment_date' => '2027-03-20']);
        $this->delivery($this->customer($this->homs, '2027-03-02 09:00:00'), '100.00', ['expected_payment_date' => '2027-04-20']);
        $this->delivery($this->customer($this->homs, '2027-01-01 09:00:00'), '100.00', ['status' => DeliveryStatus::Cancelled]);

        $response = $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data');

        $region = $this->aleppo->region;
        $this->assertEquals([
            'governorate' => ['id' => $this->aleppo->id, 'name' => 'حلب'],
            'region' => ['id' => $region->id, 'name' => $region->name, 'class' => $region->class->value],
            'active_customers' => 2,
            'visited_points_pct' => 33.33,
            'products_available_pct' => 0,
            'reorder_rate_pct' => 50,
            'collection_rate_pct' => 75,
        ], $response->json('data.0'));
        $response->assertJsonPath('data.1.governorate.name', 'حمص')
            ->assertJsonPath('data.1.active_customers', 1)
            ->assertJsonPath('data.1.visited_points_pct', 100)
            ->assertJsonPath('data.1.reorder_rate_pct', 0)
            ->assertJsonPath('data.1.collection_rate_pct', 0)
            // Two of four points, and one of three customers.
            ->assertJsonPath('totals.visited_points_pct', 50)
            ->assertJsonPath('totals.reorder_rate_pct', 33.33)
            ->assertJsonPath('totals.collection_rate_pct', 75);
    }

    public function test_a_product_is_available_while_an_agent_of_the_governorate_can_sell_it(): void
    {
        $kept = $this->batch('متوفر');
        $this->receive($kept, $this->store, 5);
        $this->receive($this->batch('متوفر ثان', '2027-03-10'), $this->store, 5);
        $this->receive($this->batch('منته', '2027-03-09'), $this->store, 5);
        $suspended = $this->batch('موقوف');
        $this->receive($suspended, $this->store, 5);
        $suspended->forceFill(['status' => BatchStatus::Suspended])->save();
        // In the warehouse only; not a product; no longer sold.
        $this->receive($this->batch('مستودع'), $this->warehouse, 5);
        $this->receive($this->sample('عينة'), $this->bag, 5);
        $this->receive($this->batch('قديم', '2028-01-01', Item::factory()->create(['is_active' => false])), $this->store, 5);
        // The same product at a second agent, who works in both.
        $second = Agent::factory()->create();
        $second->governorates()->attach([$this->aleppo->id, $this->homs->id]);
        $this->receive($kept, $second->location()->sole(), 5);

        // Of five products sold: two in Aleppo and one in Homs.
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.*.products_available_pct', [40, 20])
            ->assertJsonPath('totals.products_available_pct', 30);

        $second->update(['is_active' => false]);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.*.products_available_pct', [40, 0]);
    }

    public function test_a_month_gone_by_is_judged_on_its_last_day(): void
    {
        // The last second of February in Damascus, and the first of March.
        $this->receive($this->batch('أ', '2027-02-28'), $this->store, 5, '2027-02-28 20:59:59');
        $this->receive($this->batch('ب'), $this->store, 5, '2027-02-28 21:00:00');
        $sold = $this->batch('ج');
        $this->receive($sold, $this->store, 5, '2027-02-01 09:00:00');
        $this->move($sold, $this->store, $this->warehouse, 5, at: '2027-03-02 09:00:00');
        $this->receive($this->batch('د', '2027-02-27'), $this->store, 5, '2027-02-01 09:00:00');

        $this->getJson(self::URL.'?month=2027-02')->assertOk()->assertJsonPath('data.0.products_available_pct', 50);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.products_available_pct', 25);
    }

    public function test_a_governorate_shows_the_region_it_was_in_that_month(): void
    {
        $old = $this->aleppo->region_id;
        $new = Region::factory()->create()->id;
        DB::table('governorate_regions')->insert([
            ['governorate_id' => $this->aleppo->id, 'region_id' => $old, 'effective_month' => '2027-01'],
            ['governorate_id' => $this->aleppo->id, 'region_id' => $new, 'effective_month' => '2027-03'],
        ]);
        $this->aleppo->update(['region_id' => $new]);

        $this->getJson(self::URL.'?month=2027-02')->assertOk()->assertJsonPath('data.0.region.id', $old);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.region.id', $new);
    }

    public function test_a_user_limited_to_governorates_sees_only_theirs(): void
    {
        $role = Role::query()->create(['name' => 'custom', 'label' => 'مخصص', 'platform' => UserType::Web, 'is_system' => false]);
        $role->givePermissionTo('dashboard.sales_manager');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->governorates()->attach($this->homs);
        $this->delivery($this->customer($this->aleppo, '2027-03-02 09:00:00'), '100.00');
        $this->signIn($user);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.governorate.id', $this->homs->id)->assertJsonPath('data.0.active_customers', 0);
    }

    public function test_it_takes_as_many_queries_however_many_governorates_there_are(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $count();
        $few = $count();

        foreach (Governorate::factory()->count(3)->create() as $governorate) {
            $this->visit(VisitPoint::factory()->create(['governorate_id' => $governorate->id]));
            $this->delivery($this->customer($governorate, '2027-03-02 09:00:00'), '10.00');
        }

        $this->assertSame($few, $count());
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function visit(VisitPoint $point, array $changes = []): Visit
    {
        return Visit::factory()->create(['rep_id' => $this->rep->id, 'visit_point_id' => $point->id, 'ended_at' => now(), ...$changes]);
    }

    private function customer(Governorate $governorate, string $firstDeliveryAt): Customer
    {
        $customer = Customer::factory()->create(['agent_id' => $this->agentUser->agent_id, 'governorate_id' => $governorate->id]);
        $customer->forceFill(['first_delivery_at' => $firstDeliveryAt])->save();

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function delivery(Customer $customer, string $value, array $changes = []): Delivery
    {
        return Delivery::factory()->create(['customer_id' => $customer->id, 'estimated_value' => $value, 'delivered_at' => '2027-03-02 09:00:00', ...$changes]);
    }
}
