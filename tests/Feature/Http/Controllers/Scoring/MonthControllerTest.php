<?php

namespace Tests\Feature\Http\Controllers\Scoring;

use App\Enums\AuditAction;
use App\Enums\MonthWinnerKind;
use App\Enums\SystemRole;
use App\Models\ComparisonGroupVersion;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\ManualRating;
use App\Models\MonthClosing;
use App\Models\MonthlyCustomerScore;
use App\Models\MonthlyScore;
use App\Models\MonthWinner;
use App\Support\Holidays;
use Illuminate\Support\Facades\Auth;

class MonthControllerTest extends ScoringTestCase
{
    private const string CLOSING = '/api/v1/month-closings/'.self::MONTH;

    private const string WINNERS = '/api/v1/month-winners/'.self::MONTH;

    public function test_the_routes_are_closed_to_others(): void
    {
        Auth::forgetGuards();
        $this->getJson(self::CLOSING)->assertUnauthorized();
        $this->getJson(self::WINNERS)->assertUnauthorized();
        $this->postJson(self::WINNERS.'/approve')->assertUnauthorized();

        $this->signIn($this->person(SystemRole::It, 'جاد'));
        $this->getJson(self::CLOSING)->assertForbidden();
        $this->getJson(self::WINNERS)->assertForbidden();
        $this->postJson(self::WINNERS.'/approve')->assertForbidden();
    }

    public function test_a_month_that_is_none_or_has_not_begun(): void
    {
        foreach (['month-closings', 'month-winners'] as $path) {
            $this->getJson("/api/v1/{$path}/2027-13")->assertNotFound();
            $this->getJson("/api/v1/{$path}/2027-04")->assertUnprocessable()->assertJsonPath('code', 'month_in_future');
        }

        $this->postJson('/api/v1/month-winners/2027-04/approve', ['kind' => 'CUSTOMER', 'subject_id' => 1])->assertUnprocessable()->assertJsonPath('code', 'month_in_future');
    }

    public function test_a_month_waits_for_the_ratings_that_are_missing(): void
    {
        $accountant = $this->person(SystemRole::Accounting, 'هبة');
        $legal = $this->person(SystemRole::Legal, 'جمال');
        $this->person(SystemRole::Rep, 'سامر');
        ManualRating::factory()->create(['user_id' => $accountant->id, 'month' => self::MONTH]);

        $this->getJson(self::CLOSING)->assertOk()->assertExactJson(['data' => [
            'month' => self::MONTH,
            'status' => 'WAITING',
            'fifth_work_day' => '2027-03-06',
            'missing_manual_ratings' => [['id' => $legal->id, 'name' => 'جمال']],
            'missing_expenses' => [['category_id' => $this->transport()->id, 'name' => 'المواصلات']],
            'closed_at' => null,
            'fifth_work_day_passed' => true,
        ]]);
        $this->getJson('/api/v1/month-closings/2027-03')->assertOk()
            ->assertJsonPath('data.status', 'OPEN')
            ->assertJsonPath('data.fifth_work_day_passed', false)
            ->assertJsonCount(2, 'data.missing_manual_ratings');

        MonthClosing::query()->updateOrCreate(['month' => self::MONTH], ['closed_at' => now()]);
        $this->getJson(self::CLOSING)->assertOk()
            ->assertJsonPath('data.status', 'CLOSED')
            ->assertJsonPath('data.missing_manual_ratings', [])
            ->assertJsonPath('data.missing_expenses', [])
            ->assertJsonPath('data.closed_at', '2027-03-10T09:00:00.000000Z');
    }

    public function test_a_holiday_puts_the_fifth_work_day_off(): void
    {
        foreach (['2027-03-01', '2027-03-08', '2027-03-09'] as $date) {
            Holiday::factory()->create(['date' => $date]);
        }

        app(Holidays::class)->forget();

        $this->getJson(self::CLOSING)->assertOk()->assertJsonPath('data.fifth_work_day', '2027-03-07')->assertJsonPath('data.status', 'WAITING');
        $this->travelTo('2027-03-07 20:59:59');
        $this->getJson(self::CLOSING)->assertOk()->assertJsonPath('data.status', 'OPEN');
        $this->travelTo('2027-03-07 21:00:00');
        $this->getJson(self::CLOSING)->assertOk()->assertJsonPath('data.status', 'WAITING');
    }

    public function test_there_are_no_winners_before_the_month_is_closed(): void
    {
        $this->getJson(self::WINNERS)->assertConflict()->assertJsonPath('code', 'month_not_closed');
        $this->postJson(self::WINNERS.'/approve', ['kind' => 'CUSTOMER', 'subject_id' => 1])->assertConflict()->assertJsonPath('code', 'month_not_closed');
    }

    public function test_the_highest_without_a_deduction_is_put_forward_and_equal_ones_together(): void
    {
        $scores = $this->closedGroup(['سامر' => ['90.00', true], 'هدى' => ['80.00', false], 'باسم' => ['80.00', false], 'رامي' => ['70.00', false], 'آدم' => [null, false]]);
        $customer = $this->closedCustomer('75.00');

        $rows = $this->getJson(self::WINNERS)->assertOk()->assertJsonCount(2, 'data')->json('data');

        $this->assertSame(['EMPLOYEE', 'المندوبون', self::MONTH, null], [$rows[0]['kind'], $rows[0]['group']['name'], $rows[0]['month'], $rows[0]['approved']]);
        $this->assertEquals([
            ['subject_id' => $scores['باسم'], 'name' => 'باسم', 'total' => 80, 'tied' => true],
            ['subject_id' => $scores['هدى'], 'name' => 'هدى', 'total' => 80, 'tied' => true],
        ], $rows[0]['nominees']);
        $this->assertEquals([['subject_id' => $scores['سامر'], 'name' => 'سامر', 'total' => 90]], $rows[0]['excluded_for_deduction']);
        $this->assertEquals(['سامر', 'باسم', 'هدى', 'رامي', 'آدم'], array_column($rows[0]['candidates'], 'name'));
        $this->assertNull($rows[1]['group']);
        $this->assertEquals([['subject_id' => $customer->id, 'name' => $customer->name, 'total' => 75, 'tied' => false]], $rows[1]['nominees']);
    }

    public function test_one_of_the_equal_ones_is_approved_without_a_reason_and_only_once(): void
    {
        $scores = $this->closedGroup(['هدى' => ['80.00', false], 'باسم' => ['80.00', false]]);
        $input = ['kind' => 'EMPLOYEE', 'group_id' => $this->groupId(), 'subject_id' => $scores['هدى']];

        $this->postJson(self::WINNERS.'/approve', $input)->assertOk()
            ->assertJsonPath('data.approved.subject_id', $scores['هدى'])
            ->assertJsonPath('data.approved.name', 'هدى')
            ->assertJsonPath('data.approved.reason', null)
            ->assertJsonPath('data.approved.by.id', $this->executive->id)
            ->assertJsonPath('data.approved.at', '2027-03-10T09:00:00.000000Z');
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::MonthWinnerApprove, 'user_id' => $this->executive->id]);

        $this->postJson(self::WINNERS.'/approve', [...$input, 'subject_id' => $scores['باسم']])->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('current_status', 'APPROVED')
            ->assertJsonPath('decided_by.id', $this->executive->id);
        $this->assertDatabaseHas('month_winners', ['subject_id' => $scores['هدى']]);
    }

    public function test_choosing_another_takes_a_reason_even_with_a_deduction(): void
    {
        $scores = $this->closedGroup(['سامر' => ['90.00', true], 'هدى' => ['80.00', false]]);
        $input = ['kind' => 'EMPLOYEE', 'group_id' => $this->groupId(), 'subject_id' => $scores['سامر']];

        $this->postJson(self::WINNERS.'/approve', $input)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::WINNERS.'/approve', [...$input, 'reason' => '  '])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(self::WINNERS.'/approve', [...$input, 'reason' => 'جهد استثنائي'])->assertOk()->assertJsonPath('data.approved.reason', 'جهد استثنائي');
    }

    public function test_with_a_deduction_on_everyone_nobody_is_put_forward(): void
    {
        $scores = $this->closedGroup(['سامر' => ['90.00', true]]);

        $this->getJson(self::WINNERS)->assertOk()->assertJsonPath('data.0.nominees', [])->assertJsonCount(1, 'data.0.candidates');
        $this->postJson(self::WINNERS.'/approve', ['kind' => 'EMPLOYEE', 'group_id' => $this->groupId(), 'subject_id' => $scores['سامر']])->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    public function test_a_choice_that_cannot_be_is_refused(): void
    {
        $this->closedGroup(['هدى' => ['80.00', false]]);
        $stranger = $this->person(SystemRole::Rep, 'غريب');
        $employee = ['kind' => 'EMPLOYEE', 'group_id' => $this->groupId(), 'subject_id' => $stranger->id, 'reason' => 'سبب'];

        foreach ([
            'kind' => ['subject_id' => 1],
            'subject_id' => $employee,
            'group_id' => ['kind' => 'EMPLOYEE', 'subject_id' => $stranger->id],
        ] as $field => $input) {
            $this->postJson(self::WINNERS.'/approve', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->postJson(self::WINNERS.'/approve', [...$employee, 'group_id' => 0])->assertUnprocessable()->assertJsonValidationErrors('group_id');
        // No customer received anything in the month.
        $this->postJson(self::WINNERS.'/approve', ['kind' => 'CUSTOMER', 'subject_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_the_customer_is_approved(): void
    {
        $customer = $this->closedCustomer('75.00');

        $this->postJson(self::WINNERS.'/approve', ['kind' => 'CUSTOMER', 'subject_id' => $customer->id])->assertOk()
            ->assertJsonPath('data.kind', 'CUSTOMER')
            ->assertJsonPath('data.approved.name', $customer->name);
    }

    public function test_the_executives_decisions_list_what_waits(): void
    {
        $scores = $this->closedGroup(['هدى' => ['80.00', false]]);
        $this->closedCustomer('75.00');
        $winners = MonthWinner::query()->orderBy('id')->get();
        // Of a month that is over; the closed one's needs none.
        $waiting = MonthlyScore::factory()->create(['user_id' => $this->person(SystemRole::Legal, 'جمال')->id, 'month' => '2027-01', 'has_manual_item' => true, 'created_at' => '2027-02-01 09:00:00']);
        $rated = MonthlyScore::factory()->create(['user_id' => $this->person(SystemRole::Accounting, 'هبة')->id, 'month' => '2027-01', 'has_manual_item' => true]);
        ManualRating::factory()->create(['user_id' => $rated->user_id, 'month' => '2027-01']);

        $rows = $this->getJson('/api/v1/me/pending-decisions?kind[]=EMPLOYEE_OF_MONTH&kind[]=MANUAL_RATING')->assertOk()->json('data');

        $this->assertEquals([
            ['MANUAL_RATING', $waiting->id, 'E08', false, ['user_id' => $waiting->user_id, 'month' => '2027-01']],
            ['EMPLOYEE_OF_MONTH', $winners[0]->id, 'E09', false, ['month' => self::MONTH, 'kind' => 'EMPLOYEE', 'group_id' => $this->groupId()]],
            ['EMPLOYEE_OF_MONTH', $winners[1]->id, 'E09', false, ['month' => self::MONTH, 'kind' => 'CUSTOMER', 'group_id' => null]],
        ], array_map(fn (array $row): array => [$row['kind'], $row['ref_id'], $row['screen'], $row['delegable'], $row['meta']], $rows));

        $this->postJson(self::WINNERS.'/approve', ['kind' => 'EMPLOYEE', 'group_id' => $this->groupId(), 'subject_id' => $scores['هدى']])->assertOk();
        $this->putJson('/api/v1/manual-ratings', ['user_id' => $waiting->user_id, 'month' => '2027-01', 'score' => '80'])->assertOk();
        $this->getJson('/api/v1/me/pending-decisions?kind[]=EMPLOYEE_OF_MONTH&kind[]=MANUAL_RATING')->assertOk()->assertJsonPath('data.*.ref_id', [$winners[1]->id]);
    }

    private function groupId(): int
    {
        return ComparisonGroupVersion::query()->where('name', 'المندوبون')->sole()->comparison_group_id;
    }

    /**
     * The representatives' group in the closed February.
     *
     * @param  array<string, array{0: ?string, 1: bool}>  $members  Each one's total, and whether they had a deduction, by name.
     * @return array<string, int> Their ids.
     */
    private function closedGroup(array $members): array
    {
        $group = ['month' => self::MONTH, 'comparison_group_id' => $this->groupId(), 'comparison_group_name' => 'المندوبون'];
        $ids = [];

        foreach ($members as $name => [$total, $hasDeduction]) {
            $ids[$name] = $this->person(SystemRole::Rep, $name)->id;
            MonthlyScore::factory()->create([...$group, 'user_id' => $ids[$name], 'role_key' => SystemRole::Rep, 'status' => 'FINAL', 'total' => $total, 'has_deduction' => $hasDeduction]);
        }

        MonthWinner::factory()->create([...$group, 'kind' => MonthWinnerKind::Employee]);
        MonthClosing::query()->updateOrCreate(['month' => self::MONTH], ['closed_at' => now()]);

        return $ids;
    }

    private function closedCustomer(string $total): Customer
    {
        MonthWinner::factory()->create(['month' => self::MONTH]);
        MonthClosing::query()->updateOrCreate(['month' => self::MONTH], ['closed_at' => now()]);

        return MonthlyCustomerScore::factory()->create(['month' => self::MONTH, 'total' => $total])->customer;
    }
}
