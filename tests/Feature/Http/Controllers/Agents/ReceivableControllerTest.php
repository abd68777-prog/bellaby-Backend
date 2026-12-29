<?php

namespace Tests\Feature\Http\Controllers\Agents;

use App\Actions\SaveGovernorate;
use App\Enums\DeliveryStatus;
use App\Enums\SystemRole;
use App\Models\Delivery;
use App\Models\Governorate;
use App\Models\Region;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReceivableControllerTest extends DeliveryTestCase
{
    private const string RECEIVABLES = '/api/v1/receivables';

    protected function setUp(): void
    {
        parent::setUp();

        $this->owed('100.00', '2027-03-01');
        $this->owed('300.00', '2027-03-05', DeliveryStatus::Paid);
        $this->owed('50.00', '2027-03-12', DeliveryStatus::ApprovalPending);
        $this->owed('50.00', '2027-03-31', DeliveryStatus::WrittenOff);
        // Neither due this month nor counted anywhere.
        $this->owed('999.00', '2027-03-15', DeliveryStatus::Cancelled);
        $this->owed('40.00', '2027-02-10');
    }

    public function test_a_guest_receives_a_401_and_logistics_a_403(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::RECEIVABLES)->assertUnauthorized();

        $this->signIn($this->logistics);
        $this->getJson(self::RECEIVABLES)->assertForbidden();
    }

    public function test_the_month_counts_what_fell_due_in_it_and_what_of_it_was_paid(): void
    {
        $this->signIn(User::factory()->withRole(SystemRole::Accounting)->create());

        $this->getJson(self::RECEIVABLES)->assertOk()
            ->assertJsonPath('data.0.due_value', '500.00')
            ->assertJsonPath('data.0.paid_value', '300.00')
            ->assertJsonPath('data.0.collection_rate_pct', 60)
            ->assertJsonPath('data.0.overdue_value', '140.00')
            ->assertJsonPath('data.0.overdue_deliveries', 2)
            ->assertJsonPath('totals.due_value', '500.00')
            ->assertJsonPath('totals.due_soon_count', 1);

        $this->getJson(self::RECEIVABLES.'?month=2027-02')->assertOk()
            ->assertJsonPath('totals.due_value', '40.00')
            ->assertJsonPath('totals.collection_rate_pct', 0);
        $this->getJson(self::RECEIVABLES.'?from=2027-03-05&to=2027-03-12')->assertOk()
            ->assertJsonPath('totals.due_value', '350.00');
    }

    public function test_the_totals_add_up_the_agents_and_an_agent_sees_its_own_row(): void
    {
        $other = Delivery::factory()->create(['estimated_value' => '500.00', 'expected_payment_date' => '2027-03-20', 'status' => DeliveryStatus::Paid]);

        $this->getJson(self::RECEIVABLES)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('totals.due_value', '500.00');

        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());
        $this->getJson(self::RECEIVABLES)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('totals.due_value', '1000.00')
            ->assertJsonPath('totals.collection_rate_pct', 80);
        $this->getJson(self::RECEIVABLES."?agent_id={$other->agent_id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.collection_rate_pct', 100);
        $this->getJson(self::RECEIVABLES.'?region_id=999')->assertJsonCount(0, 'data')->assertJsonPath('totals.due_value', '0.00');
    }

    public function test_an_agent_without_deliveries_still_has_its_row(): void
    {
        Delivery::query()->delete();

        $this->getJson(self::RECEIVABLES)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.due_value', '0.00');
    }

    public function test_a_governorate_that_moves_counts_in_its_new_region_from_the_next_month(): void
    {
        $governorate = Governorate::query()->findOrFail($this->customer->governorate_id);
        $old = $governorate->region_id;
        $new = Region::factory()->create()->id;
        // Adding a governorate counts it in its region from that month.
        DB::table('governorate_regions')->insert(['governorate_id' => $governorate->id, 'region_id' => $old, 'effective_month' => '2027-03']);
        app(SaveGovernorate::class)->update($governorate, ['region_id' => $new]);
        $this->owed('70.00', '2027-04-05');
        $this->signIn(User::factory()->withRole(SystemRole::Executive)->create());

        $due = fn (int $region, string $month): string => $this->getJson(self::RECEIVABLES."?region_id={$region}&month={$month}")->assertOk()->json('totals.due_value');

        $this->assertSame(['500.00', '0.00'], [$due($old, '2027-03'), $due($new, '2027-03')]);
        $this->assertSame(['0.00', '70.00'], [$due($old, '2027-04'), $due($new, '2027-04')]);
    }

    public function test_a_month_is_not_mixed_with_a_range(): void
    {
        $this->withoutContractCheck()->getJson(self::RECEIVABLES.'?month=2027-03&from=2027-03-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['month']);
    }

    private function owed(string $value, string $due, DeliveryStatus $status = DeliveryStatus::Unpaid): void
    {
        Delivery::factory()->create([
            'customer_id' => $this->customer->id,
            'agent_id' => $this->agentUser->agent_id,
            'estimated_value' => $value,
            'expected_payment_date' => $due,
            'status' => $status,
        ]);
    }
}
