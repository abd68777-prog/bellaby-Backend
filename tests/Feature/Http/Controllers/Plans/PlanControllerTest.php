<?php

namespace Tests\Feature\Http\Controllers\Plans;

use App\Enums\DeliveryStatus;
use App\Enums\Department;
use App\Enums\ItemType;
use App\Enums\ListKey;
use App\Enums\PlanMetric;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Governorate;
use App\Models\MonthClosing;
use App\Models\Region;
use App\Models\Visit;
use App\Models\VisitItem;
use App\Models\VisitPoint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The plan and what was achieved of it, with figures worked out by hand.
 */
class PlanControllerTest extends PlanTestCase
{
    private const string SALES = self::PLANS.'/SALES/2027-03';

    private const string SCIENTIFIC = self::PLANS.'/SCIENTIFIC_OFFICE/2027-03';

    public function test_who_sees_the_plan_of_a_department(): void
    {
        $this->plan(Department::Sales, []);
        $this->plan(Department::ScientificOffice, []);

        foreach ([[$this->executive, 200, 200], [$this->salesManager, 200, 403], [$this->scientificManager, 403, 200], [$this->person(SystemRole::Accounting, 'هالة'), 403, 403]] as [$user, $sales, $scientific]) {
            $this->signIn($user);
            $this->getJson(self::SALES)->assertStatus($sales);
            $this->getJson(self::SCIENTIFIC)->assertStatus($scientific);
        }

        Auth::forgetGuards();
        $this->getJson(self::SALES)->assertUnauthorized();
    }

    public function test_a_plan_that_was_not_made_or_a_wrong_path_receives_a_404(): void
    {
        $this->getJson(self::SALES)->assertNotFound();
        $this->getJson(self::PLANS.'/SALES/2027-13')->assertNotFound();
        $this->getJson(self::PLANS.'/MARKETING/2027-03')->assertNotFound();
    }

    public function test_a_department_without_targets_in_numbers_has_an_empty_plan(): void
    {
        $this->plan(Department::Accounting, []);

        $this->getJson(self::PLANS.'/ACCOUNTING/2027-03')->assertOk()
            ->assertJsonPath('data.targets', [])
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.source_report_id', null)
            ->assertJsonPath('data.pending_revision', null)
            ->assertJsonPath('data.revisions_history', [])
            ->assertJsonPath('data.versions', [[
                'version' => 1, 'reason' => null, 'approved_by' => ['id' => $this->executive->id, 'name' => 'رنا'], 'approved_at' => '2027-02-27T09:00:00.000000Z',
            ]]);
    }

    public function test_the_figures_are_final_once_the_month_is_closed(): void
    {
        $this->plan(Department::Sales, [], self::MONTH);

        $this->getJson(self::PLANS.'/SALES/2027-02')->assertJsonPath('data.month_status', 'WAITING')->assertJsonPath('data.is_final', false);

        MonthClosing::query()->updateOrCreate(['month' => self::MONTH], ['closed_at' => now()]);
        $this->getJson(self::PLANS.'/SALES/2027-02')->assertJsonPath('data.month_status', 'CLOSED')->assertJsonPath('data.is_final', true);
    }

    public function test_what_the_scientific_office_achieved(): void
    {
        [$pharmacy, $clinic] = [$this->entry(ListKey::VisitPointTypes, 'صيدلية'), $this->entry(ListKey::VisitPointTypes, 'عيادة')];
        [$children, $heart] = [$this->entry(ListKey::Specialties, 'أطفال'), $this->entry(ListKey::Specialties, 'قلب')];
        [$milk, $sample] = [$this->item('حليب'), $this->item('عينة حليب', ItemType::Sample)];
        $rep = $this->person(SystemRole::Rep, 'سامر');
        $atPharmacy = VisitPoint::factory()->create(['type_id' => $pharmacy->id]);
        $atChildren = VisitPoint::factory()->create(['type_id' => $clinic->id, 'specialty_id' => $children->id]);
        $atHeart = VisitPoint::factory()->create(['type_id' => $clinic->id, 'specialty_id' => $heart->id]);
        // The first instant of March in Damascus, and the last of February.
        $this->visits($rep, 2, ['visit_point_id' => $atPharmacy->id, 'started_at' => '2027-02-28 21:00:00']);
        $this->visits($rep, 5, ['visit_point_id' => $atPharmacy->id, 'started_at' => '2027-02-28 20:59:59']);
        $this->visits($rep, 1, ['visit_point_id' => $atChildren->id, 'started_at' => '2027-03-02 08:00:00', 'verification_status' => 'FLAGGED']);
        $this->visits($rep, 1, ['visit_point_id' => $atHeart->id, 'started_at' => '2027-03-02 08:00:00']);
        $this->visits($rep, 1, ['visit_point_id' => $atChildren->id, 'started_at' => '2027-03-02 08:00:00', 'verification_status' => 'REJECTED']);
        $this->visits($rep, 1, ['visit_point_id' => $atChildren->id, 'started_at' => '2027-03-02 08:00:00', 'ended_at' => null]);
        // Every visit but the first discussed the milk and handed out three.
        $batch = Batch::factory()->create(['item_id' => $sample->id]);

        foreach (Visit::query()->orderBy('id')->skip(1)->take(50)->get() as $visit) {
            $visit->discussedItems()->attach($milk);
            VisitItem::factory()->create(['visit_id' => $visit->id, 'batch_id' => $batch->id, 'quantity' => 3]);
        }

        $this->plan(Department::ScientificOffice, [
            $this->target(PlanMetric::Visits, 8),
            $this->target(PlanMetric::CategoryVisits, 1, ['visit_point_type_id' => $pharmacy->id]),
            $this->target(PlanMetric::CategoryVisits, 4, ['visit_point_type_id' => $clinic->id, 'specialty_id' => $children->id]),
            $this->target(PlanMetric::ItemDiscussions, 6, ['item_id' => $milk->id]),
            $this->target(PlanMetric::ItemSamples, 10, ['item_id' => $sample->id]),
        ]);

        $targets = $this->getJson(self::SCIENTIFIC)->assertOk()->json('data.targets');

        $this->assertSame([[8, 4, 50], [1, 2, 200], [4, 1, 25], [6, 3, 50], [10, 9, 90]], $this->figures($targets));
        $this->assertSame(['الزيارات', 'صيدلية', 'عيادة — أطفال', 'حليب', 'عينة حليب'], array_column($targets, 'label'));
        $this->assertSame(['الزيارات', 'صيدلية', 'أطفال', 'حليب', 'عينة حليب'], array_column($targets, 'short_label'));
        $this->assertSame($children->id, $targets[2]['specialty']['id']);

        // The scores: no target makes up for another.
        $this->assertIndicators([
            'visit_plan' => [50, 15],
            'target_categories' => [62.5, 12.5],
            'product_plan' => [70, 10.5],
        ], $this->scientificManager, self::THIS_MONTH);

        $this->signIn($this->scientificManager);
        $this->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonPath('data.has_plan', true)
            ->assertJsonPath('data.visits', ['target' => 8, 'actual' => 4, 'achievement_pct' => 50])
            ->assertJsonPath('data.category_visits', ['target' => 5, 'actual' => 3, 'achievement_pct' => 60])
            ->assertJsonPath('data.item_discussions', ['target' => 6, 'actual' => 3, 'achievement_pct' => 50])
            ->assertJsonPath('data.item_samples', ['target' => 10, 'actual' => 9, 'achievement_pct' => 90]);
        $this->getJson("/api/v1/dashboard/summary?governorate_id={$atHeart->governorate_id}")->assertOk()
            ->assertJsonPath('data.has_plan', true)
            ->assertJsonPath('data.visits', ['target' => null, 'actual' => 1, 'achievement_pct' => null])
            ->assertJsonPath('data.item_samples', ['target' => null, 'actual' => 3, 'achievement_pct' => null]);
        $other = $this->person(SystemRole::Rep, 'هدى');
        $this->getJson("/api/v1/dashboard/summary?rep_id={$other->id}")->assertOk()
            ->assertJsonPath('data.category_visits', ['target' => null, 'actual' => 0, 'achievement_pct' => null]);
    }

    public function test_what_sales_achieved(): void
    {
        [$coast, $north] = Region::factory()->count(2)->sequence(['name' => 'الساحل'], ['name' => 'الشمال'])->create();
        $inCoast = Governorate::factory()->create(['region_id' => $coast->id]);
        // In the north now, but still of the coast in March.
        $moving = Governorate::factory()->create(['region_id' => $north->id]);
        DB::table('governorate_regions')->insert([
            ['governorate_id' => $moving->id, 'region_id' => $coast->id, 'effective_month' => '2027-01'],
            ['governorate_id' => $moving->id, 'region_id' => $north->id, 'effective_month' => '2027-04'],
        ]);
        $inNorth = Governorate::factory()->create(['region_id' => $north->id]);
        [$noor, $sham, $unplanned] = Agent::factory()->count(3)->sequence(['name' => 'النور'], ['name' => 'الشام'], ['name' => 'الأمل'])->create();
        $agentUser = $this->person(SystemRole::Agent, 'نبيل', ['agent_id' => $noor->id]);
        $milk = $this->item('حليب');
        $batch = Batch::factory()->create(['item_id' => $milk->id]);
        // Lines of 10.00 a piece.
        $sell = function (Agent $agent, Governorate $governorate, int $quantity, string $at = '2027-03-02 09:00:00', array $more = [], int $returned = 0) use ($batch): void {
            $customer = Customer::factory()->for($agent)->create(['governorate_id' => $governorate->id]);
            $customer->forceFill(['first_delivery_at' => $at])->save();
            $delivery = Delivery::factory()->create(['customer_id' => $customer->id, 'delivered_at' => $at, 'estimated_value' => ($quantity - $returned) * 10, ...$more]);
            DeliveryLine::factory()->create(['delivery_id' => $delivery->id, 'batch_id' => $batch->id, 'quantity' => $quantity, 'returned_accepted' => $returned]);
        };
        $sell($noor, $inCoast, 10, returned: 2);
        $sell($noor, $moving, 5, '2027-02-28 21:00:00');
        $sell($noor, $moving, 7, '2027-02-28 20:59:59');
        $sell($noor, $inNorth, 4, more: ['status' => DeliveryStatus::WrittenOff]);
        $sell($sham, $inCoast, 20);
        $sell($unplanned, $inNorth, 3);
        Delivery::factory()->create(['customer_id' => Customer::query()->firstOrFail()->id, 'delivered_at' => '2027-03-03 09:00:00', 'estimated_value' => '500.00', 'status' => DeliveryStatus::Cancelled]);

        $this->plan(Department::Sales, [
            $this->target(PlanMetric::SalesValue, '260.00', ['agent_id' => $noor->id, 'region_id' => $coast->id]),
            $this->target(PlanMetric::SalesValue, '80.50', ['agent_id' => $noor->id, 'region_id' => $north->id]),
            $this->target(PlanMetric::SalesValue, 100, ['agent_id' => $sham->id, 'region_id' => $coast->id]),
            $this->target(PlanMetric::NewCustomers, 4, ['agent_id' => $noor->id, 'region_id' => $coast->id]),
            $this->target(PlanMetric::ManagerVisits, 12, ['region_id' => $coast->id]),
            $this->target(PlanMetric::ItemSalesValue, 800, ['item_id' => $milk->id]),
        ]);

        $targets = $this->getJson(self::SALES)->assertOk()->json('data.targets');

        $this->assertSame([[260, 130, 50], [80.5, 40, 49.69], [100, 200, 200], [4, 2, 50], [12, null, null], [800, 400, 50]], $this->figures($targets));
        $this->assertSame(['النور — الساحل', 'النور — الشمال', 'الشام — الساحل', 'النور — الساحل', 'الساحل', 'حليب'], array_column($targets, 'label'));

        // All 400.00 of the company out of 440.50, and all five new customers.
        $this->assertIndicators(['sales' => [90.81, 31.78], 'new_customers' => [125, 10], 'own_visits' => null], $this->salesManager, self::THIS_MONTH);
        // 170.00 out of 340.50.
        $this->assertIndicators(['sales_target' => [49.93, 19.97]], $agentUser, self::THIS_MONTH);

        $this->signIn($this->salesManager);
        $this->getJson('/api/v1/dashboard/summary')->assertOk()
            ->assertJsonPath('data.has_plan', true)
            ->assertJsonPath('data.sales_value', ['target' => 440.5, 'actual' => 400, 'achievement_pct' => 90.81])
            ->assertJsonPath('data.new_customers', ['target' => 4, 'actual' => 5, 'achievement_pct' => 125])
            ->assertJsonPath('data.manager_visits', ['target' => 12, 'actual' => null, 'achievement_pct' => null]);
        $this->getJson("/api/v1/dashboard/summary?agent_id={$noor->id}")->assertOk()
            ->assertJsonPath('data.sales_value', ['target' => 340.5, 'actual' => 170, 'achievement_pct' => 49.93])
            ->assertJsonPath('data.manager_visits.target', null);
        $this->getJson("/api/v1/dashboard/summary?governorate_id={$inCoast->id}")->assertOk()
            ->assertJsonPath('data.sales_value', ['target' => null, 'actual' => 280, 'achievement_pct' => null]);

        $this->signIn($this->executive);
        $board = $this->getJson('/api/v1/dashboard/executive?month=2027-03')->assertOk()
            ->assertJsonPath('data.item_targets.0.item.id', $milk->id)
            ->assertJsonPath('data.item_targets.0.achievement_pct', 50)
            ->assertJsonPath('data.agent_targets.*.agent.name', ['النور', 'الشام'])
            ->assertJsonPath('data.agent_targets.*.target', ['340.50', '100.00'])
            ->assertJsonPath('data.agent_targets.*.actual', ['170.00', '200.00']);
        $this->assertCount(1, $board->json('data.item_targets'));
    }

    public function test_without_targets_the_indicators_are_not_measured(): void
    {
        $agentUser = $this->person(SystemRole::Agent, 'نبيل', ['agent_id' => Agent::factory()->create()->id]);
        $other = Agent::factory()->create();
        $this->plan(Department::Sales, [$this->target(PlanMetric::SalesValue, 100, ['agent_id' => $other->id, 'region_id' => Region::factory()->create()->id])], self::MONTH);

        // Nothing was sold: a zero for whoever has a target, and nothing for the rest.
        $this->assertIndicators(['sales' => [0, 0], 'new_customers' => null], $this->salesManager);
        $this->assertIndicators(['sales_target' => null], $agentUser);
        $this->assertIndicators(['visit_plan' => null, 'target_categories' => null, 'product_plan' => null], $this->scientificManager);
    }

    public function test_it_takes_as_many_queries_however_many_rows_there_are(): void
    {
        $regions = Region::factory()->count(2)->create();
        $rows = fn (int $agents): array => Agent::factory()->count($agents)->create()->flatMap(fn (Agent $agent) => $regions->flatMap(fn (Region $region): array => [
            $this->target(PlanMetric::SalesValue, 10, ['agent_id' => $agent->id, 'region_id' => $region->id]),
            $this->target(PlanMetric::NewCustomers, 10, ['agent_id' => $agent->id, 'region_id' => $region->id]),
        ]))->values()->all();
        $this->plan(Department::Sales, $rows(1));
        $this->plan(Department::Sales, $rows(6), self::MONTH);
        $queries = function (string $month): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::PLANS."/SALES/{$month}")->assertOk();

            return count(DB::getQueryLog());
        };
        $queries(self::THIS_MONTH);

        $this->assertSame($queries(self::THIS_MONTH), $queries(self::MONTH));
    }

    /**
     * @param  list<array<string, mixed>>  $targets
     * @return list<array{int|float, int|float|null, int|float|null}>
     */
    private function figures(array $targets): array
    {
        return array_map(fn (array $target): array => [$target['target'], $target['actual'], $target['achievement_pct']], $targets);
    }
}
