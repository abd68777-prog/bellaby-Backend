<?php

namespace Tests\Feature\Http\Controllers\Scoring;

use App\Enums\AuditAction;
use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\ComparisonGroupSet;
use App\Models\ComparisonGroupVersion;
use App\Models\Customer;
use App\Models\Deduction;
use App\Models\Delegation;
use App\Models\Governorate;
use App\Models\KpiWeightSet;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\MonthlyScore;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class ScoreControllerTest extends ScoringTestCase
{
    private const string RATINGS = '/api/v1/manual-ratings';

    public function test_the_routes_are_closed_to_others(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::URL.'?month='.self::MONTH)->assertUnauthorized();
        $this->putJson(self::RATINGS, [])->assertUnauthorized();

        $this->signIn($this->person(SystemRole::WarehouseWorker, 'باسم'));
        $this->getJson(self::URL.'?month='.self::MONTH)->assertForbidden();
        $this->putJson(self::RATINGS, [])->assertForbidden();
    }

    #[DataProvider('refusedFilters')]
    public function test_a_filter_that_cannot_be_read_is_refused(string $query, string $field): void
    {
        $this->getJson(self::URL."?{$query}")->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedFilters(): array
    {
        return [
            'no month' => ['', 'month'],
            'a month written otherwise' => ['month=2027-2', 'month'],
            'a month to come' => ['month=2027-04', 'month'],
            'a role that is not rated' => ['month=2027-02&role_key=executive', 'role_key'],
            'a flag that is no boolean' => ['month=2027-02&has_manual_item=maybe', 'has_manual_item'],
        ];
    }

    public function test_scores_are_ranked_in_their_groups_and_equal_ones_share_a_place(): void
    {
        $rep = $this->person(SystemRole::Rep, 'سامر', ['created_at' => '2027-02-27 12:00:00']);
        $this->visits($rep, 2);
        [$first, $tied, $last, $unmeasured] = array_map(fn (string $name): User => $this->person(SystemRole::WarehouseWorker, $name), ['دانا', 'باسم', 'عمر', 'آدم']);
        $this->tasks($first, 3, 4);
        $this->tasks($tied, 3, 4);
        $this->tasks($last, 1, 4);
        // An account opened after the month, or closed before its end, is not rated in it.
        $this->person(SystemRole::WarehouseWorker, 'جديد', ['created_at' => '2027-03-01 09:00:00']);
        $this->person(SystemRole::WarehouseWorker, 'سابق', ['deactivated_at' => '2027-02-28 20:59:59']);
        $leftAfter = $this->person(SystemRole::WarehouseWorker, 'يوسف', ['deactivated_at' => '2027-02-28 21:00:00']);

        $rows = $this->getJson(self::URL.'?month='.self::MONTH)->assertOk()->json('data');

        $this->assertEquals([
            [$rep->id, 'المندوبون', 50, 1],
            [$tied->id, 'الإداريون', 75, 1],
            [$first->id, 'الإداريون', 75, 1],
            [$last->id, 'الإداريون', 25, 3],
            [$unmeasured->id, 'الإداريون', null, null],
            [$leftAfter->id, 'الإداريون', null, null],
        ], array_map(fn (array $row): array => [$row['user']['id'], $row['comparison_group']['name'], $row['total'], $row['rank']], $rows));
        $this->assertSame(['PROVISIONAL'], array_values(array_unique(array_column($rows, 'status'))));
        $this->assertEquals(['key' => 'tasks_on_time', 'label' => Kpi::TasksOnTime->label(), 'weight' => 60, 'raw_value' => 75, 'score' => 45, 'unit' => 'PERCENT'], $rows[1]['kpis'][0]);
    }

    public function test_the_filters(): void
    {
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');
        $accountant = $this->person(SystemRole::Accounting, 'هبة');
        $rep = $this->person(SystemRole::Rep, 'سامر');
        $groupId = ComparisonGroupVersion::query()->where('name', 'المندوبون')->sole()->comparison_group_id;

        foreach ([
            'role_key=accounting' => [$accountant->id],
            "group_id={$groupId}" => [$rep->id],
            "user_id={$worker->id}" => [$worker->id],
            'has_manual_item=true' => [$accountant->id],
            'has_manual_item=false&role_key=warehouse_worker' => [$worker->id],
            'group_id=0' => [],
        ] as $query => $expected) {
            $this->getJson(self::URL.'?month='.self::MONTH."&{$query}")->assertOk()->assertJsonPath('data.*.user.id', $expected);
        }
    }

    public function test_an_indicator_without_weight_is_left_out_and_the_agents_coefficient_applies_to_the_total(): void
    {
        KpiWeightSet::factory()->create(['role_key' => SystemRole::Agent, 'effective_month' => self::MONTH, 'weights' => ['sales_target' => 40, 'payments_on_time' => 60, 'active_customers' => 0, 'repeat_orders' => 0]]);
        $set = ComparisonGroupSet::factory()->create(['effective_month' => self::MONTH]);
        ComparisonGroupVersion::factory()->create(['comparison_group_set_id' => $set->id, 'name' => 'المكتب', 'role_keys' => ['agent', 'warehouse_worker'], 'agent_coefficient' => 1.15]);
        $agent = Agent::factory()->create();
        $user = $this->person(SystemRole::Agent, 'نبيل', ['agent_id' => $agent->id]);
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');
        $customer = Customer::factory()->for($agent)->create(['created_at' => '2027-01-20 09:00:00']);

        foreach (['2027-02-10 09:00:00', '2027-02-10 10:00:00', '2027-02-10 11:00:00', null] as $collectedAt) {
            $this->delivery(['customer_id' => $customer->id, 'expected_payment_date' => '2027-02-15', 'collected_at' => $collectedAt]);
        }

        $this->tasks($worker, 4, 5);
        $score = $this->score($user);

        $this->assertSame(['sales_target', 'payments_on_time'], array_column($score['kpis'], 'key'));
        // 75 × 1.15, which passes the worker's 80.
        $this->assertEquals([86.25, 1.15, 1], [$score['total'], $score['agent_coefficient_applied'], $score['rank']]);
        $this->assertEquals([80, null, 2], [$this->score($worker)['total'], $this->score($worker)['agent_coefficient_applied'], $this->score($worker)['rank']]);
    }

    public function test_a_supervisor_sees_their_representatives_with_the_places_they_have_among_all(): void
    {
        [$governorate, $elsewhere] = Governorate::factory()->count(2)->create();
        $supervisor = $this->person(SystemRole::Supervisor, 'مازن');
        $supervisor->governorates()->attach($governorate);
        $rep = $this->person(SystemRole::Rep, 'سامر', ['created_at' => '2027-02-27 12:00:00']);
        $rep->governorates()->attach($governorate);
        $better = $this->person(SystemRole::Rep, 'هدى', ['created_at' => '2027-02-27 12:00:00']);
        $better->governorates()->attach($elsewhere);
        $this->visits($rep, 5);
        $this->visits($better, 10);
        $forExecutive = $this->score($rep);

        $this->signIn($supervisor);
        $this->getJson(self::URL.'?month='.self::MONTH)->assertOk()->assertJsonPath('data', [$forExecutive]);

        $this->assertSame(2, $forExecutive['rank']);
        $this->getJson(self::URL.'?month='.self::MONTH."&user_id={$better->id}")->assertOk()->assertJsonPath('data', []);
        $this->getJson("/api/v1/users/{$better->id}/profile")->assertForbidden();
    }

    public function test_a_deduction_marks_the_score_unless_it_was_reversed(): void
    {
        [$deducted, $reversed] = [$this->person(SystemRole::Rep, 'سامر'), $this->person(SystemRole::Rep, 'هدى')];
        Deduction::factory()->create(['user_id' => $deducted->id, 'month' => self::MONTH]);
        $mistake = Deduction::factory()->create(['user_id' => $reversed->id, 'month' => self::MONTH]);
        Deduction::factory()->reversing($mistake)->create();

        $this->assertSame([true, false], [$this->score($deducted)['has_deduction'], $this->score($reversed)['has_deduction']]);
        $this->assertFalse($this->score($deducted, '2027-03')['has_deduction']);
    }

    public function test_a_closed_month_is_read_as_it_was_kept(): void
    {
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');
        MonthlyScore::factory()->create(['user_id' => $worker->id, 'month' => self::MONTH, 'status' => 'FINAL', 'total' => '71.50', 'kpis' => [], 'rank' => 4]);
        MonthClosing::factory()->create(['month' => self::MONTH]);
        // What arrives late changes nothing.
        $this->tasks($worker, 0, 3);

        $score = $this->score($worker);

        $this->assertSame(['FINAL', 71.5, 4], [$score['status'], $score['total'], $score['rank']]);
    }

    public function test_the_executive_rates_and_changes_the_rating(): void
    {
        $accountant = $this->person(SystemRole::Accounting, 'هبة');
        $input = ['user_id' => $accountant->id, 'month' => self::MONTH, 'score' => '80', 'note' => 'منتظمة'];

        $this->putJson(self::RATINGS, $input)->assertOk()
            ->assertJsonPath('data.user.id', $accountant->id)
            ->assertJsonPath('data.total', 80)
            ->assertJsonPath('data.manual_rating.score', '80')
            ->assertJsonPath('data.manual_rating.note', 'منتظمة')
            ->assertJsonPath('data.manual_rating.rated_by.id', $this->executive->id)
            ->assertJsonPath('data.manual_rating.locked', false);
        $this->putJson(self::RATINGS, $input)->assertOk();
        $this->putJson(self::RATINGS, [...$input, 'score' => '60', 'note' => null])->assertOk()->assertJsonPath('data.total', 60)->assertJsonPath('data.manual_rating.note', null);

        $this->assertDatabaseCount('manual_ratings', 1);
        // The same one again is no change.
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::ManualRatingUpdate, 'user_id' => $this->executive->id]);
        $this->putJson(self::RATINGS, [...$input, 'month' => '2027-03'])->assertOk();
    }

    public function test_a_rating_that_cannot_be_is_refused(): void
    {
        $accountant = $this->person(SystemRole::Accounting, 'هبة');
        $input = ['user_id' => $accountant->id, 'month' => self::MONTH, 'score' => '80'];

        $this->putJson(self::RATINGS, [])->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'month', 'score']);
        $this->putJson(self::RATINGS, [...$input, 'score' => '75'])->assertUnprocessable()->assertJsonValidationErrors('score');
        $this->putJson(self::RATINGS, [...$input, 'month' => '2027-04'])->assertUnprocessable()->assertJsonPath('code', 'month_in_future');

        foreach ([$this->person(SystemRole::Rep, 'سامر')->id, $this->executive->id, 0] as $userId) {
            $this->putJson(self::RATINGS, [...$input, 'user_id' => $userId])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        }

        // Not by hand any more, once its weight is zero.
        KpiWeightSet::factory()->create(['role_key' => SystemRole::Accounting, 'effective_month' => self::MONTH, 'weights' => ['manual_rating' => 0, 'reports_on_time' => 50, 'tasks_on_time' => 50]]);
        $this->putJson(self::RATINGS, $input)->assertUnprocessable()->assertJsonValidationErrors('user_id');

        MonthClosing::query()->updateOrCreate(['month' => self::MONTH], ['closed_at' => now()]);
        $this->putJson(self::RATINGS, $input)->assertConflict()->assertJsonPath('code', 'month_closed');
        $this->assertDatabaseCount('manual_ratings', 0);
    }

    public function test_a_delegate_does_not_rate(): void
    {
        $delegate = $this->person(SystemRole::SalesManager, 'سعاد');
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id]);
        $this->signIn($delegate);

        $this->putJson(self::RATINGS, ['user_id' => $delegate->id, 'month' => self::MONTH, 'score' => '100'])->assertForbidden();
        $this->getJson('/api/v1/month-winners/'.self::MONTH)->assertForbidden();
    }

    public function test_the_profile_shows_the_last_six_months_to_who_may_see_them(): void
    {
        $this->travelTo('2027-08-10 09:00:00');
        $worker = $this->person(SystemRole::WarehouseWorker, 'باسم');

        foreach (['2027-02', '2027-03', '2027-05', '2027-06'] as $month) {
            MonthlyScore::factory()->create(['user_id' => $worker->id, 'month' => $month, 'status' => 'FINAL', 'total' => '60.00', 'kpis' => []]);
            MonthClosing::factory()->create(['month' => $month]);
        }

        $this->tasks($worker, 1, 2, '2027-07-10 09:00:00');
        $this->signIn($worker);
        $scores = $this->getJson('/api/v1/me/profile')->assertOk()->json('data.scores');

        // February is out of the six, and nothing was kept of April.
        $this->assertEquals([['2027-08', null, 'PROVISIONAL'], ['2027-07', 50, 'PROVISIONAL'], ['2027-06', 60, 'FINAL'], ['2027-05', 60, 'FINAL'], ['2027-03', 60, 'FINAL']],
            array_map(fn (array $score): array => [$score['month'], $score['total'], $score['status']], $scores));
        $this->assertSame(['key', 'label', 'weight', 'score'], array_keys($scores[1]['kpis'][0]));

        $this->signIn($this->executive);
        $this->getJson("/api/v1/users/{$worker->id}/profile")->assertOk()->assertJsonCount(5, 'data.scores');
        $this->signIn($this->person(SystemRole::It, 'جاد'));
        $this->getJson("/api/v1/users/{$worker->id}/profile")->assertOk()->assertJsonPath('data.scores', []);
    }

    public function test_the_executives_board_has_the_groups_and_the_lowest_of_each(): void
    {
        [$worker, $low, $lowToo] = array_map(fn (string $name): User => $this->person(SystemRole::WarehouseWorker, $name), ['باسم', 'دانا', 'عمر']);
        $this->person(SystemRole::WarehouseWorker, 'آدم');
        $this->tasks($worker, 2, 2);
        $this->tasks($low, 1, 2);
        $this->tasks($lowToo, 1, 2);
        Deduction::factory()->create(['user_id' => $low->id, 'month' => self::MONTH]);
        $group = ComparisonGroupVersion::query()->where('name', 'الإداريون')->sole();
        $named = ['id' => $group->comparison_group_id, 'name' => 'الإداريون'];
        $user = fn (User $user): array => $user->only(['id', 'name']);

        $data = $this->getJson('/api/v1/dashboard/executive?month='.self::MONTH)->assertOk()->json('data');

        $this->assertEquals([
            ['group' => $named, 'user' => $user($low), 'total' => 50],
            ['group' => $named, 'user' => $user($lowToo), 'total' => 50],
        ], $data['lowest_by_score']);
        $this->assertEquals([['group' => $named, 'scores' => [
            ['user' => $user($worker), 'total' => 100, 'has_deduction' => false],
            ['user' => $user($low), 'total' => 50, 'has_deduction' => true],
            ['user' => $user($lowToo), 'total' => 50, 'has_deduction' => false],
        ]]], $data['score_groups']);
    }

    public function test_more_employees_take_no_more_queries(): void
    {
        $fill = function (): void {
            foreach (SystemRole::rated() as $role) {
                $user = $this->person($role, fake()->name(), $role === SystemRole::Agent ? ['agent_id' => Agent::factory()->create()->id] : []);
                $user->governorates()->attach(Governorate::factory()->create());
                ManualRating::factory()->create(['user_id' => $user->id, 'month' => self::MONTH]);
                $this->tasks($user, 1, 1);

                if ($role === SystemRole::Rep) {
                    $this->workedDay($user, '2027-02-24');
                    $this->visits($user, 2);
                }
            }
        };
        $queries = function (): int {
            $this->signIn($this->executive);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL.'?month='.self::MONTH)->assertOk();

            return count(DB::getQueryLog());
        };
        $fill();
        $queries();
        $before = $queries();
        $fill();
        $fill();

        $this->assertSame($before, $queries());
    }
}
