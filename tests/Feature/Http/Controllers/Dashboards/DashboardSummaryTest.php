<?php

namespace Tests\Feature\Http\Controllers\Dashboards;

use App\Enums\AgentReturnStatus;
use App\Enums\CloseSource;
use App\Enums\DeliveryStatus;
use App\Enums\DisputeStatus;
use App\Enums\LeaveStatus;
use App\Enums\RatingScale;
use App\Enums\ReturnStatus;
use App\Enums\SampleRequestStatus;
use App\Enums\StockCountStatus;
use App\Enums\SystemRole;
use App\Enums\TransferStatus;
use App\Enums\UserType;
use App\Enums\VisitPointStatus;
use App\Enums\VisitVerification;
use App\Enums\WithdrawStatus;
use App\Models\Agent;
use App\Models\AgentReturn;
use App\Models\AttendanceSession;
use App\Models\Customer;
use App\Models\CustomerReturn;
use App\Models\DailyReport;
use App\Models\DamageReport;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Dispute;
use App\Models\Governorate;
use App\Models\Holiday;
use App\Models\Item;
use App\Models\Leave;
use App\Models\Location;
use App\Models\MonthClosing;
use App\Models\Role;
use App\Models\SampleRequest;
use App\Models\StockCount;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use App\Models\WithdrawRequest;
use App\Support\Holidays;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Http\Controllers\Stock\StockTestCase;

/**
 * Today is Wednesday 2027-03-10. The 5th was a Friday.
 */
class DashboardSummaryTest extends StockTestCase
{
    private const string URL = '/api/v1/dashboard/summary';

    private const string ATTENDANCE = '/api/v1/accounting/attendance-report';

    private Governorate $aleppo;

    private Governorate $homs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aleppo = Governorate::factory()->create(['name' => 'حلب']);
        $this->homs = Governorate::factory()->create(['name' => 'حمص']);
        $this->agentUser->agent?->governorates()->attach($this->aleppo);
        $this->rep->governorates()->attach($this->aleppo);
    }

    public function test_a_guest_receives_a_401_and_a_role_without_a_board_a_403(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();

        foreach ([SystemRole::Executive, SystemRole::Monitoring] as $role) {
            $this->as($role);
            $this->getJson(self::URL)->assertForbidden();
        }
    }

    /**
     * The contract lets a board leave fields out, so its check would miss one.
     *
     * @param  list<string>  $fields
     */
    #[DataProvider('boards')]
    public function test_each_role_gets_its_own_board(SystemRole $role, string $kind, array $fields): void
    {
        $this->signIn($role === SystemRole::Agent ? $this->agentUser : User::factory()->withRole($role)->create());

        $board = $this->getJson(self::URL)->assertOk()->json('data');

        $this->assertSame(['kind', ...$fields], array_keys($board));
        $this->assertSame($kind, $board['kind']);
        $this->assertSame($board, $this->getJson(self::URL."?kind={$kind}")->assertOk()->json('data'));
    }

    /**
     * @return array<string, array{SystemRole, string, list<string>}>
     */
    public static function boards(): array
    {
        return [
            'logistics' => [SystemRole::Logistics, 'warehouse', [
                'low_stock_count', 'expiring_batches_count', 'transfers_unconfirmed_count', 'agent_returns_in_transit_count', 'stock_counts_in_progress_count',
                'stock_counts_submitted_count', 'sample_requests_new_count', 'withdraw_requests_open_count', 'damage_pending_count', 'my_open_tasks_count',
                'my_assigned_counts_count',
            ]],
            'warehouse worker' => [SystemRole::WarehouseWorker, 'warehouse', ['my_open_tasks_count', 'my_assigned_counts_count']],
            'supervisor' => [SystemRole::Supervisor, 'supervisor', [
                'work_date', 'is_holiday', 'visits_today', 'reps_started_today', 'planned_visits_today', 'reps_total', 'reps_on_leave_today',
                'reports_pending_rating', 'nearest_rating_due_at', 'reports_overdue_rating', 'leaves_pending', 'attendance_alerts',
            ]],
            'sales manager' => [SystemRole::SalesManager, 'sales_manager', [
                'month', 'is_final', 'has_plan', 'sales_value', 'new_customers', 'manager_visits', 'collection_rate_pct', 'unpaid_value', 'overdue_value',
                'stalled_deliveries_count', 'reorder_rate_pct', 'pending_decisions_count', 'returns_pending_count',
            ]],
            'scientific manager' => [SystemRole::ScientificManager, 'scientific_manager', [
                'month', 'is_final', 'has_plan', 'visits', 'category_visits', 'item_discussions', 'item_samples', 'visits_today', 'reps_started_today',
                'reps_total', 'visited_points_pct', 'sample_requests_open_count',
            ]],
            'accounting' => [SystemRole::Accounting, 'accounting', [
                'month', 'month_status', 'fifth_work_day', 'missing_expenses_count', 'collected_value_month', 'deliveries_value_month', 'unpaid_value', 'overdue_value', 'leaves_pending_count',
            ]],
            'agent' => [SystemRole::Agent, 'agent', [
                'month', 'sales_estimate_month', 'new_customers_month', 'unpaid_value', 'overdue_value', 'overdue_deliveries', 'due_soon_count',
                'collection_rate_pct_month', 'transfers_in_transit', 'returns_pending', 'stock_total', 'expiring_quantity',
            ]],
        ];
    }

    public function test_the_kind_picks_among_the_boards_the_user_may_open(): void
    {
        $role = Role::query()->create(['name' => 'custom', 'label' => 'مخصص', 'platform' => UserType::Web, 'is_system' => false]);
        $role->givePermissionTo(['dashboard.accounting', 'dashboard.sales_manager']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->signIn($user);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.kind', 'sales_manager');
        $this->getJson(self::URL.'?kind=accounting')->assertOk()->assertJsonPath('data.kind', 'accounting');
        $this->getJson(self::URL.'?kind=agent')->assertForbidden();
        $this->getJson(self::URL.'?kind=executive')->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->getJson(self::URL.'?kind[]=accounting')->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    /**
     * @param  list<string>  $accepted
     */
    #[DataProvider('filters')]
    public function test_a_board_refuses_the_filters_that_are_not_its_own(SystemRole $role, array $accepted): void
    {
        $this->signIn($role === SystemRole::Agent ? $this->agentUser : User::factory()->withRole($role)->create());

        foreach (['month' => '2027-02', 'agent_id' => 1, 'rep_id' => 1, 'governorate_id' => 1, 'from' => '2027-03-01', 'to' => '2027-03-02'] as $filter => $value) {
            $response = $this->getJson(self::URL."?{$filter}={$value}");

            in_array($filter, $accepted, true) ? $response->assertOk() : $response->assertUnprocessable()->assertJsonValidationErrors($filter);
        }
    }

    /**
     * @return array<string, array{SystemRole, list<string>}>
     */
    public static function filters(): array
    {
        return [
            'warehouse' => [SystemRole::Logistics, []],
            'supervisor' => [SystemRole::Supervisor, ['rep_id', 'governorate_id']],
            'sales manager' => [SystemRole::SalesManager, ['month', 'agent_id', 'governorate_id']],
            'scientific manager' => [SystemRole::ScientificManager, ['month', 'rep_id', 'governorate_id']],
            'accounting' => [SystemRole::Accounting, ['month', 'agent_id', 'governorate_id']],
            'agent' => [SystemRole::Agent, ['month']],
        ];
    }

    public function test_the_month_is_the_current_one_unless_another_that_has_begun_is_asked_for(): void
    {
        $this->as(SystemRole::SalesManager);
        MonthClosing::factory()->create(['month' => '2027-02']);

        $this->getJson(self::URL)->assertJsonPath('data.month', '2027-03')->assertJsonPath('data.is_final', false);
        $this->getJson(self::URL.'?month=2027-02')->assertJsonPath('data.month', '2027-02')->assertJsonPath('data.is_final', true);
        $this->getJson(self::URL.'?month=march')->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson(self::URL.'?month=2027-04')->assertUnprocessable()->assertJsonPath('code', 'month_in_future');

        // Already April in Damascus.
        $this->travelTo('2027-03-31 21:00:00');
        $this->getJson(self::URL)->assertJsonPath('data.month', '2027-04');
    }

    public function test_the_warehouse_board_counts_what_logistics_has_to_follow(): void
    {
        $other = Location::factory()->create();
        $low = Item::factory()->create(['min_stock' => 10]);
        $this->receive($this->batch('قليل', '2028-01-01', $low), $this->warehouse, 9);
        Item::factory()->create(['min_stock' => 10, 'is_active' => false]);
        // Two that expire soon or have, one of them in two warehouses.
        $soon = $this->batch('قريب', '2027-04-01');
        $this->receive($soon, $this->warehouse, 5);
        $this->receive($soon, $other, 5);
        $this->receive($this->batch('منته', '2027-03-01'), $this->warehouse, 5);
        // Not in a warehouse, and gone.
        $this->receive($this->batch('عند الوكيل', '2027-04-01'), $this->store, 5);
        $gone = $this->batch('نفد', '2027-04-01');
        $this->receive($gone, $this->warehouse, 5);
        $this->move($gone, $this->warehouse, $this->store, 5);
        $this->transfer($this->store, '2027-03-08 09:00:00');
        $this->transfer($this->store, '2027-03-08 09:00:01');
        $this->transfer($this->bag, '2027-03-01 09:00:00', TransferStatus::Received);
        AgentReturn::factory()->create(['status' => AgentReturnStatus::InTransit]);
        AgentReturn::factory()->create();
        StockCount::factory()->create(['assigned_to' => $this->logistics->id]);
        StockCount::factory()->create();
        StockCount::factory()->submitted()->create(['assigned_to' => $this->logistics->id]);
        SampleRequest::factory()->create(['rep_id' => $this->rep->id]);
        SampleRequest::factory()->create(['rep_id' => $this->rep->id, 'status' => SampleRequestStatus::Dispatched]);
        WithdrawRequest::factory()->create(['rep_id' => $this->rep->id]);
        WithdrawRequest::factory()->create(['rep_id' => $this->rep->id, 'status' => WithdrawStatus::HandedOver]);
        DamageReport::factory()->create();
        DamageReport::factory()->create(['status' => ReturnStatus::Damaged]);

        $this->assertSame([
            'kind' => 'warehouse',
            'low_stock_count' => 1,
            'expiring_batches_count' => 2,
            'transfers_unconfirmed_count' => 1,
            'agent_returns_in_transit_count' => 1,
            'stock_counts_in_progress_count' => 2,
            'stock_counts_submitted_count' => 1,
            'sample_requests_new_count' => 1,
            'withdraw_requests_open_count' => 1,
            'damage_pending_count' => 1,
            'my_open_tasks_count' => 0,
            'my_assigned_counts_count' => 1,
        ], $this->getJson(self::URL)->assertOk()->json('data'));
    }

    public function test_a_warehouse_worker_gets_only_the_counts_given_to_them(): void
    {
        $worker = User::factory()->withRole(SystemRole::WarehouseWorker)->create();
        StockCount::factory()->count(2)->create(['assigned_to' => $worker->id]);
        StockCount::factory()->create(['assigned_to' => $worker->id, 'status' => StockCountStatus::Approved]);
        StockCount::factory()->create();
        $this->signIn($worker);

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['kind' => 'warehouse', 'my_open_tasks_count' => 0, 'my_assigned_counts_count' => 2]]);
    }

    public function test_the_supervisor_board_is_of_today_in_the_supervisors_governorates(): void
    {
        $supervisor = $this->supervisor();
        $second = $this->rep('نور', $this->aleppo);
        $away = $this->rep('هادي', $this->homs);
        $this->rep('سابق', $this->aleppo)->forceFill(['deactivated_at' => now()])->save();
        AttendanceSession::factory()->create(['rep_id' => $this->rep->id, 'planned_visits' => 7]);
        AttendanceSession::factory()->create(['rep_id' => $this->rep->id, 'planned_visits' => 2]);
        AttendanceSession::factory()->create(['rep_id' => $away->id, 'planned_visits' => 9]);
        // Yesterday's, in Damascus.
        AttendanceSession::factory()->create(['rep_id' => $second->id, 'started_at' => '2027-03-09 20:59:59']);
        Leave::factory()->create(['user_id' => $second->id, 'approver_id' => $supervisor->id, 'from_date' => '2027-03-10', 'to_date' => '2027-03-10', 'status' => LeaveStatus::Approved]);
        $point = VisitPoint::factory()->create(['governorate_id' => $this->aleppo->id]);
        $this->visit($this->rep, $point);
        $this->visit($this->rep, $point, ['ended_at' => null]);
        $this->visit($this->rep, $point, ['verification_status' => VisitVerification::Rejected]);
        $this->visit($this->rep, $point, ['started_at' => '2027-03-09 20:59:59']);
        $this->visit($away, $point);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.work_date', '2027-03-10')
            ->assertJsonPath('data.is_holiday', false)
            ->assertJsonPath('data.visits_today', 1)
            ->assertJsonPath('data.planned_visits_today', 9)
            ->assertJsonPath('data.reps_started_today', 1)
            ->assertJsonPath('data.reps_total', 2)
            ->assertJsonPath('data.reps_on_leave_today', 1);
        $this->getJson(self::URL."?rep_id={$second->id}")->assertOk()
            ->assertJsonPath('data.reps_total', 1)
            ->assertJsonPath('data.reps_started_today', 0)
            ->assertJsonPath('data.planned_visits_today', 0)
            ->assertJsonPath('data.visits_today', 0)
            ->assertJsonPath('data.reps_on_leave_today', 1);
        // Outside the scope, the filter shows nothing.
        $this->getJson(self::URL."?rep_id={$away->id}")->assertOk()->assertJsonPath('data.reps_total', 0)->assertJsonPath('data.visits_today', 0);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertOk()->assertJsonPath('data.reps_total', 0)->assertJsonPath('data.reps_started_today', 0);

        Holiday::factory()->create(['date' => '2027-03-10']);
        app(Holidays::class)->forget();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.is_holiday', true);
    }

    public function test_late_reports_are_among_those_that_wait_for_a_rating(): void
    {
        $this->supervisor();
        // 24 work hours, and the Friday between is none: due on the 7th at 9.
        $this->report($this->rep, '2027-03-04 09:00:00');
        // Due to the second now, which is not late yet.
        $this->report($this->rep, '2027-03-09 09:00:00');
        $this->report($this->rep, '2027-03-10 08:00:00');
        $this->report($this->rep, '2027-03-08 09:00:00', ['rated_at' => now(), 'rating_score' => RatingScale::cases()[0]]);
        $this->report($this->rep('هادي', $this->homs), '2027-03-04 09:00:00');

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.reports_pending_rating', 3)
            ->assertJsonPath('data.reports_overdue_rating', 1)
            ->assertJsonPath('data.nearest_rating_due_at', '2027-03-10T09:00:00Z');

        $this->travelTo('2027-03-11 08:00:01');
        $this->getJson(self::URL."?rep_id={$this->rep->id}&governorate_id={$this->aleppo->id}")->assertOk()
            ->assertJsonPath('data.reports_pending_rating', 3)
            ->assertJsonPath('data.reports_overdue_rating', 3)
            ->assertJsonPath('data.nearest_rating_due_at', null);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertOk()->assertJsonPath('data.reports_pending_rating', 0);
    }

    public function test_the_supervisor_is_told_of_the_leaves_to_decide_and_no_other(): void
    {
        $supervisor = $this->supervisor();
        $leave = fn (User $employee, User $approver, LeaveStatus $status = LeaveStatus::Pending): Leave => Leave::factory()->create(['user_id' => $employee->id, 'approver_id' => $approver->id, 'status' => $status]);
        $leave($this->rep, $supervisor);
        $second = $this->rep('نور', $this->homs);
        $leave($second, $supervisor);
        $leave($this->rep, $supervisor, LeaveStatus::Approved);
        $leave($this->rep, User::factory()->withRole(SystemRole::Supervisor)->create());
        $leave($supervisor, User::factory()->withRole(SystemRole::Executive)->create());

        $this->getJson(self::URL)->assertJsonPath('data.leaves_pending', 2);
        $this->getJson('/api/v1/leaves?scope=to_decide')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson(self::URL."?rep_id={$this->rep->id}")->assertJsonPath('data.leaves_pending', 1);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertJsonPath('data.leaves_pending', 1);
    }

    public function test_the_attendance_alerts_are_those_of_the_attendance_report(): void
    {
        // The five work days are the 3rd, 4th, 6th, 7th and 9th.
        Holiday::factory()->create(['date' => '2027-03-08']);
        app(Holidays::class)->forget();
        $this->rep->forceFill(['created_at' => '2027-03-02 10:00:00'])->save();
        $second = $this->rep('نور', $this->aleppo, '2027-03-02 10:00:00');
        $day = fn (User $rep, string $start, int $hours, CloseSource $source = CloseSource::Manual) => AttendanceSession::factory()->closed($hours, $source)->create(['rep_id' => $rep->id, 'started_at' => $start]);
        // Two short sessions make a full day.
        $day($this->rep, '2027-03-03 06:00:00', 4);
        $day($this->rep, '2027-03-03 11:00:00', 4);
        $day($this->rep, '2027-03-04 06:00:00', 3);
        $day($this->rep, '2027-03-06 06:00:00', 3, CloseSource::Auto);
        $day($this->rep, '2027-03-08 06:00:00', 1);
        $day($second, '2027-03-09 06:00:00', 2);
        // Today is not over, and the 2nd is a sixth day back.
        $day($second, '2027-03-10 05:00:00', 1);
        $this->supervisor();

        $alerts = $this->getJson(self::URL)->assertOk()->json('data.attendance_alerts');
        $ofSecond = $this->getJson(self::URL."?rep_id={$second->id}")->assertOk()->json('data.attendance_alerts');
        $elsewhere = $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertOk()->json('data.attendance_alerts');

        $this->assertSame(['short_days' => 2, 'absences' => 6, 'auto_closed' => 1, 'since' => '2027-03-03'], $alerts);
        $this->assertSame(['short_days' => 1, 'absences' => 4, 'auto_closed' => 0, 'since' => '2027-03-03'], $ofSecond);
        $this->assertSame(['short_days' => 0, 'absences' => 0, 'auto_closed' => 0, 'since' => '2027-03-03'], $elsewhere);

        // Nobody had an account before the 3rd, so the month so far is the same days.
        $this->as(SystemRole::Accounting);
        $this->withoutContractFields('data.rows.*._kind', 'data.rows.*._reverses_id');
        $report = $this->getJson(self::ATTENDANCE.'?month=2027-03')->assertOk()->json('data.totals');
        $this->assertSame([$report['short_days'], $report['absences'], $report['auto_closed']], [$alerts['short_days'], $alerts['absences'], $alerts['auto_closed']]);
    }

    public function test_the_sales_board_counts_the_month_of_sales(): void
    {
        $old = $this->customer($this->aleppo, '2027-01-05 09:00:00');
        $this->delivery($old, '100.00', '2027-03-02 09:00:00');
        // The first instant of March in Damascus, and the last of February.
        $new = $this->customer($this->homs, '2027-02-28 21:00:00');
        $this->delivery($new, '40.50', '2027-02-28 21:00:00');
        $february = $this->customer($this->homs, '2027-02-28 20:59:59');
        $this->delivery($february, '7.00', '2027-02-28 20:59:59');
        // Written off ones were delivered; cancelled ones never were.
        $this->delivery($old, '10.00', '2027-03-03 09:00:00', ['status' => DeliveryStatus::WrittenOff]);
        $this->delivery($february, '500.00', '2027-03-04 09:00:00', ['status' => DeliveryStatus::Cancelled]);
        $agentId = $this->agentUser->agent_id;
        $other = $this->customer($this->aleppo, '2027-03-09 09:00:00', Agent::factory()->create());
        $this->delivery($other, '20.00', '2027-03-09 09:00:00');
        $this->as(SystemRole::SalesManager);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.has_plan', false)
            ->assertJsonPath('data.sales_value', ['target' => null, 'actual' => 170.5, 'achievement_pct' => null])
            ->assertJsonPath('data.new_customers', ['target' => null, 'actual' => 2, 'achievement_pct' => null])
            ->assertJsonPath('data.manager_visits', ['target' => null, 'actual' => null, 'achievement_pct' => null])
            // One of the three who received this month had received before.
            ->assertJsonPath('data.reorder_rate_pct', 33.33);
        $this->getJson(self::URL."?agent_id={$agentId}")->assertJsonPath('data.sales_value.actual', 150.5)->assertJsonPath('data.new_customers.actual', 1)->assertJsonPath('data.reorder_rate_pct', 50);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertJsonPath('data.sales_value.actual', 40.5)->assertJsonPath('data.new_customers.actual', 1)->assertJsonPath('data.reorder_rate_pct', 0);
        $this->getJson(self::URL.'?month=2027-02')->assertJsonPath('data.sales_value.actual', 7)->assertJsonPath('data.new_customers.actual', 1);
    }

    public function test_a_second_delivery_in_the_same_month_is_a_reorder_and_a_later_one_is_not(): void
    {
        $twice = $this->customer($this->aleppo, '2027-02-10 09:00:00');
        $this->delivery($twice, '1.00', '2027-02-10 09:00:00');
        $this->delivery($twice, '1.00', '2027-02-20 09:00:00');
        // Their second came only in March.
        $once = $this->customer($this->aleppo, '2027-02-11 09:00:00');
        $this->delivery($once, '1.00', '2027-02-11 09:00:00');
        $this->delivery($once, '1.00', '2027-03-01 09:00:00');
        $this->as(SystemRole::SalesManager);

        $this->getJson(self::URL.'?month=2027-02')->assertOk()->assertJsonPath('data.reorder_rate_pct', 50);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.reorder_rate_pct', 100);
        $this->getJson(self::URL.'?month=2027-01')->assertOk()->assertJsonPath('data.reorder_rate_pct', 0);
    }

    public function test_the_money_owed_is_that_of_the_receivables(): void
    {
        $customer = $this->customer($this->aleppo, '2027-01-01 09:00:00');
        $this->delivery($customer, '300.00', '2027-02-01 09:00:00', ['expected_payment_date' => '2027-03-05', 'status' => DeliveryStatus::Paid, 'collected_at' => '2027-02-28 21:00:00']);
        $this->delivery($customer, '100.00', '2027-02-01 09:00:00', ['expected_payment_date' => '2027-03-09']);
        $this->delivery($customer, '50.00', '2027-02-01 09:00:00', ['expected_payment_date' => '2027-03-10', 'status' => DeliveryStatus::ApprovalPending]);
        $this->delivery($customer, '25.00', '2027-02-01 09:00:00', ['expected_payment_date' => '2027-02-20', 'status' => DeliveryStatus::Paid, 'collected_at' => '2027-02-28 20:59:59']);
        $this->delivery($this->customer($this->homs, '2027-01-01 09:00:00', Agent::factory()->create()), '80.00', '2027-03-01 09:00:00', ['expected_payment_date' => '2027-01-01']);
        $this->as(SystemRole::Accounting);
        $totals = $this->getJson('/api/v1/receivables')->assertOk()->json('totals');

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.collected_value_month', '300.00')
            ->assertJsonPath('data.deliveries_value_month', '80.00')
            ->assertJsonPath('data.unpaid_value', '230.00')
            ->assertJsonPath('data.overdue_value', '180.00');
        $this->assertSame('180.00', $totals['overdue_value']);
        // What is owed is as of today, whatever the month.
        $this->getJson(self::URL.'?month=2027-02')->assertJsonPath('data.collected_value_month', '25.00')->assertJsonPath('data.unpaid_value', '230.00');
        $this->getJson(self::URL."?agent_id={$this->agentUser->agent_id}")->assertJsonPath('data.unpaid_value', '150.00')->assertJsonPath('data.deliveries_value_month', '0.00');
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertJsonPath('data.unpaid_value', '80.00')->assertJsonPath('data.collected_value_month', '0.00');

        $this->as(SystemRole::SalesManager);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.collection_rate_pct', $totals['collection_rate_pct'])
            ->assertJsonPath('data.unpaid_value', '230.00')
            ->assertJsonPath('data.overdue_value', '180.00');

        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.unpaid_value', '150.00')
            ->assertJsonPath('data.overdue_value', '100.00')
            ->assertJsonPath('data.overdue_deliveries', 1)
            ->assertJsonPath('data.due_soon_count', 1)
            ->assertJsonPath('data.collection_rate_pct_month', 66.67)
            ->assertJsonPath('data.sales_estimate_month', '0.00');
    }

    public function test_the_stalled_deliveries_are_those_the_list_calls_stalled(): void
    {
        $customer = $this->customer($this->aleppo, '2027-01-01 09:00:00');
        $due = fn (string $date, DeliveryStatus $status = DeliveryStatus::Unpaid): Delivery => $this->delivery($customer, '1.00', '2027-01-01 09:00:00', ['expected_payment_date' => $date, 'status' => $status]);
        $stalled = $due('2027-02-08');
        $due('2027-02-09');
        $due('2027-02-01', DeliveryStatus::Paid);
        $referred = $due('2027-02-01');
        Dispute::factory()->create(['delivery_id' => $referred->id, 'status' => DisputeStatus::Closed]);
        Dispute::factory()->create(['delivery_id' => $referred->id, 'status' => DisputeStatus::Stage1]);
        $returned = $due('2027-02-01');
        Dispute::factory()->create(['delivery_id' => $returned->id, 'status' => DisputeStatus::Stage1]);
        Dispute::factory()->create(['delivery_id' => $returned->id, 'status' => DisputeStatus::Closed]);
        $this->as(SystemRole::SalesManager);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.stalled_deliveries_count', 2);
        $listed = array_column($this->getJson('/api/v1/deliveries')->assertOk()->json('data'), 'is_stalled', 'id');
        $this->assertEqualsCanonicalizing([$stalled->id, $returned->id], array_keys($listed, true, true));
    }

    public function test_the_returns_that_wait_are_of_customers_and_of_agents(): void
    {
        $own = $this->agentUser->agent;
        $other = Agent::factory()->create();
        $other->governorates()->attach($this->homs);
        $return = fn (Agent $agent, Governorate $governorate, ReturnStatus $status = ReturnStatus::Pending) => CustomerReturn::factory()->create([
            'status' => $status,
            'delivery_line_id' => DeliveryLine::factory()->create(['delivery_id' => $this->delivery($this->customer($governorate, '2027-01-01 09:00:00', $agent), '1.00', '2027-01-01 09:00:00')->id])->id,
        ]);
        $return($own, $this->aleppo);
        $return($own, $this->homs);
        $return($own, $this->aleppo, ReturnStatus::Rejected);
        $return($other, $this->homs);
        AgentReturn::factory()->create(['agent_id' => $own->id]);
        AgentReturn::factory()->create(['agent_id' => $own->id, 'status' => AgentReturnStatus::InTransit]);
        AgentReturn::factory()->create(['agent_id' => $other->id]);
        DamageReport::factory()->create();
        $this->as(SystemRole::SalesManager);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.returns_pending_count', 5);
        // Three returns of customers, two of agents and a damage report wait for
        // the viewer, whatever the filter.
        $this->getJson(self::URL."?agent_id={$other->id}")->assertJsonPath('data.returns_pending_count', 2)->assertJsonPath('data.pending_decisions_count', 6);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonPath('meta.total', 6);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertJsonPath('data.returns_pending_count', 3);

        $this->signIn($this->agentUser);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.returns_pending', 3);
    }

    public function test_the_scientific_board_counts_the_visits_of_the_month_and_the_points_they_reached(): void
    {
        $second = $this->rep('نور', $this->homs);
        $points = VisitPoint::factory()->count(3)->create(['created_by' => $this->rep->id, 'governorate_id' => $this->aleppo->id]);
        $inHoms = VisitPoint::factory()->create(['created_by' => $this->rep->id, 'governorate_id' => $this->homs->id]);
        $disabled = VisitPoint::factory()->create(['created_by' => $this->rep->id, 'governorate_id' => $this->aleppo->id, 'status' => VisitPointStatus::Disabled]);
        $this->visit($this->rep, $points[0], ['started_at' => '2027-02-28 21:00:00']);
        $this->visit($this->rep, $points[0]);
        $this->visit($this->rep, $disabled);
        // Outside the governorates of the representative.
        $this->visit($this->rep, $inHoms);
        $this->visit($second, $points[1], ['verification_status' => VisitVerification::Flagged]);
        // Rejected, still open and in February.
        $this->visit($this->rep, $points[2], ['verification_status' => VisitVerification::Rejected]);
        $this->visit($this->rep, $points[2], ['ended_at' => null]);
        $this->visit($this->rep, $points[2], ['started_at' => '2027-02-28 20:59:59']);
        AttendanceSession::factory()->create(['rep_id' => $this->rep->id]);
        $manager = $this->as(SystemRole::ScientificManager);
        SampleRequest::factory()->create(['rep_id' => $this->rep->id, 'requested_by' => $manager->id]);
        SampleRequest::factory()->create(['rep_id' => $second->id, 'requested_by' => $manager->id]);
        SampleRequest::factory()->create(['rep_id' => $second->id, 'requested_by' => $manager->id, 'status' => SampleRequestStatus::Rejected]);
        SampleRequest::factory()->create(['rep_id' => $this->rep->id]);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.has_plan', false)
            ->assertJsonPath('data.visits', ['target' => null, 'actual' => 5, 'achievement_pct' => null])
            ->assertJsonPath('data.category_visits.actual', null)
            ->assertJsonPath('data.visits_today', 4)
            ->assertJsonPath('data.reps_started_today', 1)
            ->assertJsonPath('data.reps_total', 2)
            // Three of the four active points.
            ->assertJsonPath('data.visited_points_pct', 75)
            ->assertJsonPath('data.sample_requests_open_count', 2);
        // Of the three points of Aleppo, the representative's only governorate.
        $this->getJson(self::URL."?rep_id={$this->rep->id}")->assertOk()
            ->assertJsonPath('data.visits.actual', 4)
            ->assertJsonPath('data.visited_points_pct', 33.33)
            ->assertJsonPath('data.reps_total', 1)
            ->assertJsonPath('data.sample_requests_open_count', 1);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertOk()
            ->assertJsonPath('data.visits.actual', 1)
            ->assertJsonPath('data.visited_points_pct', 100)
            ->assertJsonPath('data.sample_requests_open_count', 1);
        $this->getJson(self::URL.'?month=2027-02')->assertOk()
            ->assertJsonPath('data.visits.actual', 1)
            ->assertJsonPath('data.visited_points_pct', 25)
            ->assertJsonPath('data.visits_today', 4);
    }

    public function test_a_month_waits_once_the_fifth_work_day_of_the_next_is_over(): void
    {
        $url = self::URL.'?month=2027-02';
        // The 1st to the 4th and the 6th: the 5th was a Friday. Midnight in Damascus.
        $this->travelTo('2027-03-06 20:59:59');
        $this->as(SystemRole::Accounting);
        $this->getJson($url)->assertOk()->assertJsonPath('data.month_status', 'OPEN')->assertJsonPath('data.fifth_work_day', '2027-03-06');

        $this->travelTo('2027-03-06 21:00:00');
        $this->getJson($url)->assertJsonPath('data.month_status', 'WAITING');
        $this->getJson(self::URL)->assertJsonPath('data.month_status', 'OPEN')->assertJsonPath('data.fifth_work_day', '2027-04-06');

        MonthClosing::factory()->create(['month' => '2027-02']);
        $this->getJson($url)->assertJsonPath('data.month_status', 'CLOSED');
    }

    public function test_accounting_counts_every_leave_that_waits(): void
    {
        Leave::factory()->count(2)->create();
        Leave::factory()->create(['status' => LeaveStatus::Approved]);
        $this->as(SystemRole::Accounting);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.leaves_pending_count', 2);
        $this->getJson(self::URL."?governorate_id={$this->homs->id}")->assertJsonPath('data.leaves_pending_count', 2);
    }

    public function test_an_agent_sees_its_own_agency_and_no_other(): void
    {
        $other = Agent::factory()->create();
        foreach ([[$this->store, 10], [$other->location()->sole(), 70]] as [$place, $quantity]) {
            $this->receive($this->batch("قريب {$quantity}", '2027-04-01'), $place, $quantity);
            $this->receive($this->batch("بعيد {$quantity}"), $place, $quantity);
            $this->transfer($place, '2027-03-10 08:00:00');
        }
        $this->transfer($this->store, '2027-03-01 08:00:00', TransferStatus::Received);
        $this->delivery($this->customer($this->aleppo, '2027-03-02 09:00:00'), '15.00', '2027-03-02 09:00:00');
        $this->delivery($this->customer($this->aleppo, '2027-03-02 09:00:00', $other), '99.00', '2027-03-02 09:00:00');
        $this->signIn($this->agentUser);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.sales_estimate_month', '15.00')
            ->assertJsonPath('data.new_customers_month', 1)
            ->assertJsonPath('data.transfers_in_transit', 1)
            ->assertJsonPath('data.stock_total', 20)
            ->assertJsonPath('data.expiring_quantity', 10);

        // An account with the board but without an agency sees nobody's.
        $role = Role::query()->create(['name' => 'custom', 'label' => 'مخصص', 'platform' => UserType::Web, 'is_system' => false]);
        $role->givePermissionTo('dashboard.agent');
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->signIn($user);
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.sales_estimate_month', '0.00')
            ->assertJsonPath('data.stock_total', 0)
            ->assertJsonPath('data.transfers_in_transit', 0);
    }

    #[DataProvider('roles')]
    public function test_a_board_takes_as_many_queries_however_much_there_is(SystemRole $role): void
    {
        $user = $role === SystemRole::Agent ? $this->agentUser : User::factory()->withRole($role)->create();
        $user->governorates()->attach($this->aleppo);
        $count = function () use ($user): int {
            $this->signIn($user);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $fill = function (string $name) use ($user): void {
            $rep = $this->rep($name, $this->aleppo, '2027-03-01 09:00:00');
            AttendanceSession::factory()->create(['rep_id' => $rep->id]);
            $this->report($rep, '2027-03-08 09:00:00');
            Leave::factory()->create(['user_id' => $rep->id, 'approver_id' => $user->id]);
            $this->visit($rep, VisitPoint::factory()->create(['governorate_id' => $this->aleppo->id]));
            $this->delivery($this->customer($this->aleppo, '2027-03-02 09:00:00'), '5.00', '2027-03-02 09:00:00');
            $this->receive($this->batch($name, '2027-04-01'), $this->warehouse, 5);
            StockCount::factory()->create();
        };
        $fill('أ');
        $count();
        $few = $count();

        $fill('ب');
        $fill('ج');

        $this->assertSame($few, $count());
    }

    /**
     * @return array<string, array{SystemRole}>
     */
    public static function roles(): array
    {
        return array_map(fn (array $board): array => [$board[0]], self::filters());
    }

    private function as(SystemRole $role): User
    {
        $user = User::factory()->withRole($role)->create();
        $this->signIn($user);

        return $user;
    }

    /**
     * Signed in, and in charge of Aleppo.
     */
    private function supervisor(): User
    {
        $supervisor = User::factory()->withRole(SystemRole::Supervisor)->create();
        $supervisor->governorates()->attach($this->aleppo);
        $this->signIn($supervisor);

        return $supervisor;
    }

    private function rep(string $name, Governorate $governorate, string $since = '2027-03-10 08:00:00'): User
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create(['name' => $name, 'created_at' => $since]);
        $rep->governorates()->attach($governorate);

        return $rep;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function report(User $rep, string $receivedAt, array $changes = []): DailyReport
    {
        return DailyReport::factory()->create([
            'attendance_session_id' => AttendanceSession::factory()->closed(1)->create(['rep_id' => $rep->id, 'started_at' => $receivedAt])->id,
            'received_at' => $receivedAt,
            ...$changes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function visit(User $rep, VisitPoint $point, array $changes = []): Visit
    {
        return Visit::factory()->create(['rep_id' => $rep->id, 'visit_point_id' => $point->id, 'ended_at' => now(), ...$changes]);
    }

    private function customer(Governorate $governorate, string $firstDeliveryAt, ?Agent $agent = null): Customer
    {
        $customer = Customer::factory()->create(['agent_id' => $agent->id ?? $this->agentUser->agent_id, 'governorate_id' => $governorate->id]);
        $customer->forceFill(['first_delivery_at' => $firstDeliveryAt])->save();

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function delivery(Customer $customer, string $value, string $deliveredAt, array $changes = []): Delivery
    {
        return Delivery::factory()->create(['customer_id' => $customer->id, 'estimated_value' => $value, 'delivered_at' => $deliveredAt, ...$changes]);
    }

    private function transfer(Location $to, string $sentAt, TransferStatus $status = TransferStatus::InTransit): Transfer
    {
        return Transfer::query()->forceCreate([
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $to->id,
            'status' => $status,
            'created_by' => $this->logistics->id,
            'created_at' => $sentAt,
        ]);
    }
}
