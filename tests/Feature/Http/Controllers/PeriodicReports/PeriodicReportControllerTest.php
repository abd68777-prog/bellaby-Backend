<?php

namespace Tests\Feature\Http\Controllers\PeriodicReports;

use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Enums\ReportStatus;
use App\Enums\SystemRole;
use App\Models\DepartmentRequest;
use App\Models\PeriodicReport;
use App\Models\PlanRow;
use App\Models\Task;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Who sees and writes reports, and what a draft holds.
 */
class PeriodicReportControllerTest extends PeriodicReportTestCase
{
    public function test_a_head_opens_an_optional_report(): void
    {
        $accountant = $this->accountant();
        $this->signIn($accountant);

        $id = $this->postJson(self::REPORTS, ['kind' => 'WEEKLY', 'period_start' => '2027-03-04', 'period_end' => '2027-03-10'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'DRAFT')
            ->assertJsonPath('data.department', 'ACCOUNTING')
            ->assertJsonPath('data.author.id', $accountant->id)
            ->assertJsonPath('data.is_mandatory', false)
            ->assertJsonPath('data.deadline_at', null)
            ->assertJsonPath('data.on_time', null)
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath('data.declaration_confirmed', false)
            ->assertJsonPath('data.executive_summary.summary', null)
            ->assertJsonPath('data.next_period_targets', [])
            ->json('data.id');

        $this->assertDatabaseHas('audit_logs', ['action' => 'periodic_report.create', 'entity_id' => $id, 'user_id' => $accountant->id]);
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('invalidReports')]
    public function test_an_optional_report_is_of_days_that_have_come(array $change, string $field): void
    {
        $this->signIn($this->scientificManager);

        $this->postJson(self::REPORTS, ['kind' => 'DAILY', 'period_start' => '2027-03-10', 'period_end' => '2027-03-10', ...$change])
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidReports(): array
    {
        return [
            'a mandatory kind' => [['kind' => 'MONTHLY'], 'kind'],
            'an end before the start' => [['period_end' => '2027-03-09'], 'period_end'],
            'a day to come' => [['period_end' => '2027-03-11'], 'period_end'],
        ];
    }

    public function test_only_a_head_or_a_supervisor_writes(): void
    {
        $report = ['kind' => 'DAILY', 'period_start' => '2027-03-10', 'period_end' => '2027-03-10'];

        foreach ([$this->executive, $this->person(SystemRole::Accounting, 'نور', ['department' => Department::Accounting])] as $user) {
            $this->signIn($user);
            $this->postJson(self::REPORTS, $report)->assertForbidden();
        }

        $this->signIn($this->supervisor());
        $this->postJson(self::REPORTS, $report)->assertCreated();
    }

    public function test_everything_needs_a_session_and_a_permission(): void
    {
        $id = $this->draftOf($this->scientificManager)->id;
        $calls = [['GET', ''], ['POST', ''], ['GET', "/{$id}"], ['PATCH', "/{$id}"], ['POST', "/{$id}/submit"], ['POST', "/{$id}/review"], ['POST', "/{$id}/decision"], ['GET', "/{$id}/versions"]];
        $this->signIn($this->person(SystemRole::WarehouseWorker, 'باسم'));

        foreach ($calls as [$method, $path]) {
            $this->json($method, self::REPORTS.$path)->assertForbidden();
        }

        app('auth')->forgetGuards();

        foreach ($calls as [$method, $path]) {
            $this->json($method, self::REPORTS.$path)->assertUnauthorized();
        }
    }

    public function test_an_author_sees_their_own_and_whoever_reviews_or_decides_sees_all(): void
    {
        $supervisor = $this->supervisor();
        $ofHead = $this->draftOf($this->scientificManager);
        $ofSupervisor = $this->draftOf($supervisor);

        foreach ([$this->monitor, $this->executive] as $user) {
            $this->signIn($user);
            $this->getJson(self::REPORTS.'?scope=all')->assertOk()->assertJsonCount(2, 'data');
            $this->getJson(self::REPORTS."/{$ofHead->id}")->assertOk();
            $this->getJson(self::REPORTS."/{$ofHead->id}/versions")->assertOk()->assertJsonPath('data', []);
            $this->patchJson(self::REPORTS."/{$ofHead->id}", ['cooperation' => 'لا'])->assertForbidden();
        }

        $this->signIn($this->scientificManager);
        $this->getJson(self::REPORTS)->assertOk()->assertJsonPath('data.*.id', [$ofHead->id])->assertJsonMissingPath('data.0.executive_summary');

        foreach (['', '/versions'] as $path) {
            $this->getJson(self::REPORTS."/{$ofSupervisor->id}{$path}")->assertNotFound();
        }

        $this->patchJson(self::REPORTS."/{$ofSupervisor->id}", [])->assertNotFound();
        $this->postJson(self::REPORTS."/{$ofSupervisor->id}/submit", ['declaration_confirmed' => true])->assertNotFound();
    }

    public function test_each_scope_belongs_to_a_role(): void
    {
        $draft = $this->draftOf($this->scientificManager);
        $sent = PeriodicReport::factory()->create(['author_id' => $this->accountant()->id, 'status' => ReportStatus::Submitted, 'period_start' => '2027-02-01', 'period_end' => '2027-02-28']);
        $reviewed = PeriodicReport::factory()->create(['author_id' => $sent->author_id, 'status' => ReportStatus::Reviewed]);

        $this->assertScopes($this->scientificManager, ['mine' => [$draft->id], 'to_review' => null, 'to_decide' => null, 'all' => null]);
        $this->assertScopes($this->monitor, ['mine' => [], 'to_review' => [$sent->id], 'to_decide' => null, 'all' => [$reviewed->id, $sent->id, $draft->id]]);
        $this->assertScopes($this->executive, ['mine' => [], 'to_review' => null, 'to_decide' => [$reviewed->id], 'all' => [$reviewed->id, $sent->id, $draft->id]]);
    }

    public function test_the_list_is_filtered(): void
    {
        $monthly = $this->draftOf($this->scientificManager);
        $daily = PeriodicReport::factory()->create(['author_id' => $this->accountant()->id, 'status' => ReportStatus::Submitted]);
        $this->signIn($this->executive);

        foreach ([
            'kind=MONTHLY' => $monthly, 'status=SUBMITTED' => $daily, 'department=ACCOUNTING' => $daily, 'q='.urlencode('لينا') => $monthly,
            'to=2027-02-28' => $monthly, 'from=2027-03-01' => $daily,
        ] as $filter => $expected) {
            $this->getJson(self::REPORTS."?{$filter}")->assertOk()->assertJsonPath('data.*.id', [$expected->id]);
        }

        $this->getJson(self::REPORTS.'?kind=HOURLY')->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_the_list_takes_no_query_for_each_report(): void
    {
        PeriodicReport::factory()->create(['author_id' => $this->accountant()->id]);
        $this->signIn($this->executive);
        $this->getJson(self::REPORTS)->assertOk();
        $this->getConnection()->enableQueryLog();
        $this->getJson(self::REPORTS)->assertOk();
        $queries = count($this->getConnection()->getQueryLog());

        PeriodicReport::factory()->count(4)->create();
        $this->getConnection()->flushQueryLog();
        $this->getJson(self::REPORTS)->assertOk()->assertJsonCount(5, 'data');
        $this->assertCount($queries, $this->getConnection()->getQueryLog());
    }

    public function test_a_draft_is_written_little_by_little(): void
    {
        $rep = $this->repOf($this->scientificManager);
        $report = $this->draftOf($this->scientificManager);

        $this->write($report, [
            'executive_summary' => ['summary' => 'شهر جيد'],
            'risks' => [['text' => 'نقص مندوبين', 'probability' => 'HIGH', 'impact' => 'MEDIUM'], ['text' => 'سطر ناقص']],
            'needs_from_departments' => [['to_department' => 'LOGISTICS', 'description' => 'عينات أكثر']],
            'team_evaluation' => [['user_id' => $rep->id, 'quality' => '60']],
            'head_evaluation' => ['overall' => '80', 'score_100' => 85],
            'next_period_plan' => [['title' => 'زيارة المشافي', 'responsible_id' => $rep->id], ['due_date' => '2027-03-20']],
        ])->assertOk();

        // What is not sent stays, and a list that is sent takes the place of the one before.
        $this->write($report, [
            'executive_summary' => ['achievements' => 'وصلنا لجهات جديدة'],
            'team_evaluation' => [['user_id' => $rep->id, 'overall' => '100']],
            'head_evaluation' => ['score_100' => 90],
            'next_period_plan' => [['title' => 'تدريب']],
        ])->assertOk()
            ->assertJsonPath('data.executive_summary.summary', 'شهر جيد')
            ->assertJsonPath('data.executive_summary.achievements', 'وصلنا لجهات جديدة')
            ->assertJsonPath('data.risks.*.level', ['HIGH', null])
            ->assertJsonPath('data.needs_from_departments.0.description', 'عينات أكثر')
            ->assertJsonPath('data.needs_from_departments.0.request_id', null)
            ->assertJsonPath('data.team_evaluation.0.user.id', $rep->id)
            ->assertJsonPath('data.team_evaluation.0.quality', '60')
            ->assertJsonPath('data.team_evaluation.0.overall', '100')
            ->assertJsonPath('data.head_evaluation.overall', '80')
            ->assertJsonPath('data.head_evaluation.score_100', 90)
            ->assertJsonPath('data.next_period_plan.*.title', ['تدريب'])
            ->assertJsonPath('data.next_period_plan.*.responsible_id', [null])
            ->assertJsonPath('data.author_department_members.*.id', [$rep->id, $this->scientificManager->id]);

        $this->assertDatabaseCount('department_requests', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'periodic_report.update', 'entity_id' => $report->id]);
    }

    public function test_someone_without_a_team_rates_nobody(): void
    {
        $report = $this->draftOf($this->accountant());
        $this->write($report, ['team_evaluation' => null])->assertOk()->assertJsonPath('data.team_evaluation', null);
    }

    public function test_work_is_planned_for_the_authors_own_people(): void
    {
        $supervisor = $this->supervisor();
        $ofSupervisor = $this->repOf($supervisor);
        $ofHead = $this->repOf($this->scientificManager, 'رامي');
        $plan = fn (int $id): array => ['next_period_plan' => [['title' => 'أولًا'], ['title' => 'متابعة', 'responsible_id' => $id]]];

        $report = $this->draftOf($supervisor);
        $this->write($report, $plan($ofSupervisor->id))->assertOk();
        $this->write($report, $plan($supervisor->id))->assertOk();
        $this->write($report, $plan($ofHead->id))->assertUnprocessable()
            ->assertJsonPath('code', 'plan_responsible_outside_department')->assertJsonValidationErrors('next_period_plan.1.responsible_id');

        $report = $this->draftOf($this->scientificManager);
        $this->write($report, $plan($ofSupervisor->id))->assertOk();
        $this->write($report, $plan($this->salesManager->id))->assertUnprocessable();
    }

    public function test_a_need_is_of_another_department(): void
    {
        $this->write($this->draftOf($this->accountant()), ['needs_from_departments' => [['to_department' => 'ACCOUNTING']]])
            ->assertUnprocessable()->assertJsonValidationErrors('needs_from_departments.0.to_department');
    }

    public function test_the_open_problems_go_on_to_the_next_report_until_they_are_closed(): void
    {
        $january = $this->draftOf($this->scientificManager, periodStart: '2027-01-01');
        [$parking, $cold] = $this->write($january, ['problems' => [['text' => 'سيارة معطلة'], ['text' => 'تبريد العينات']]])->assertOk()
            ->assertJsonPath('data.problems.*.status', ['OPEN', 'OPEN'])->json('data.problems.*.id');
        $february = $this->draftOf($this->scientificManager);

        $this->write($february, ['problems' => [['id' => $parking, 'status' => 'CLOSED']]])->assertOk()
            ->assertJsonPath('data.problems.*.status', ['CLOSED', 'OPEN'])
            ->assertJsonPath('data.problems.*.text', ['سيارة معطلة', 'تبريد العينات'])
            ->assertJsonPath('data.problems.*.origin_report_id', [$january->id, $january->id]);

        $march = $this->draftOf($this->scientificManager, periodStart: '2027-03-01');
        $this->getJson(self::REPORTS."/{$march->id}")->assertOk()->assertJsonPath('data.problems.*.id', [$cold]);

        // Those of others are not theirs.
        $this->write($this->draftOf($this->salesManager), ['problems' => [['id' => $cold, 'status' => 'CLOSED']]])
            ->assertUnprocessable()->assertJsonValidationErrors('problems.0.id');
    }

    public function test_the_overdue_work_is_what_was_due_in_the_period_and_is_not_done(): void
    {
        $supervisor = $this->supervisor();
        $rep = $this->repOf($supervisor);
        $late = Task::factory()->create(['assignee_id' => $rep->id, 'due_at' => '2027-02-28 20:59:59', 'title' => 'جرد العينات']);
        $ofHead = Task::factory()->create(['assignee_id' => $this->scientificManager->id, 'due_at' => '2027-02-10 09:00:00']);
        Task::factory()->create(['assignee_id' => $rep->id, 'due_at' => '2027-02-28 21:00:00']);
        Task::factory()->create(['assignee_id' => $this->salesManager->id, 'due_at' => '2027-02-10 09:00:00']);
        $request = DepartmentRequest::factory()->create(['to_department' => Department::ScientificOffice, 'due_date' => '2027-02-20']);
        DepartmentRequest::factory()->create(['to_department' => Department::ScientificOffice]);

        $report = $this->draftOf($this->scientificManager);
        $written = ['kind' => 'TASK', 'ref_id' => $late->id, 'reason' => 'إجازة', 'action' => 'إعادة إسناد', 'new_due' => '2027-03-15'];
        $this->write($report, ['overdue_work' => [$written, ['kind' => 'TASK', 'ref_id' => 999999, 'reason' => 'أُنجز']]])->assertOk()
            ->assertJsonPath('data.overdue_work.*.ref_id', [$ofHead->id, $request->id, $late->id])
            ->assertJsonPath('data.overdue_work.*.delay_days', [28, 18, 10])
            ->assertJsonPath('data.overdue_work.1.kind', 'DEPARTMENT_REQUEST')
            ->assertJsonPath('data.overdue_work.1.responsible.id', $this->scientificManager->id)
            ->assertJsonPath('data.overdue_work.2.new_due', '2027-03-15')
            ->assertJsonPath('data.overdue_work.0.reason', null);

        $this->assertSame('2027-02-28 20:59:59', $late->refresh()->due_at->toDateTimeString());

        $ofSupervisor = $this->draftOf($supervisor);
        $this->signIn($supervisor);
        $this->getJson(self::REPORTS."/{$ofSupervisor->id}")->assertOk()->assertJsonPath('data.overdue_work.*.ref_id', [$late->id]);
    }

    public function test_the_targets_start_from_the_plan_of_the_reports_month(): void
    {
        $milk = $this->item('حليب');
        $this->plan(Department::ScientificOffice, [$this->target(PlanMetric::Visits, 100), $this->target(PlanMetric::ItemDiscussions, 30, ['item_id' => $milk->id])], self::MONTH);
        [$visits, $discussions] = PlanRow::query()->orderBy('id')->pluck('id')->all();
        $tea = $this->item('شاي');
        $report = $this->draftOf($this->scientificManager);

        $this->write($report, ['next_period_targets' => [
            ['row_id' => $visits, 'target' => 120],
            $this->target(PlanMetric::ItemDiscussions, 10, ['item_id' => $tea->id]),
            ['row_id' => $discussions, 'target' => 0],
        ]])->assertOk()
            ->assertJsonPath('data.next_period_targets.*.row_id', [$visits, $discussions, null])
            ->assertJsonPath('data.next_period_targets.*.target', [120, 0, 10])
            ->assertJsonPath('data.next_period_targets.2.item.name', 'شاي');

        // The rows that were added are written again, or gone.
        $this->write($report, ['next_period_targets' => []])->assertOk()->assertJsonPath('data.next_period_targets.*.target', [120, 0]);
        $this->write($report, ['next_period_targets' => [$this->target(PlanMetric::Visits, 5)]])->assertUnprocessable()->assertJsonValidationErrors('next_period_targets.0');
        $this->write($report, ['next_period_targets' => [['row_id' => 999999, 'target' => 5]]])->assertUnprocessable()->assertJsonValidationErrors('next_period_targets.0.row_id');
    }

    public function test_only_the_monthly_report_of_a_department_that_plans_sets_targets(): void
    {
        $daily = PeriodicReport::factory()->create(['author_id' => $this->salesManager->id, 'department' => Department::Sales]);

        foreach ([$daily, $this->draftOf($this->accountant()), $this->draftOf($this->supervisor())] as $report) {
            $this->write($report, ['next_period_targets' => [$this->target(PlanMetric::Visits, 5)]])
                ->assertUnprocessable()->assertJsonValidationErrors('next_period_targets');
        }
    }

    /**
     * @param  array<string, ?list<int>>  $expected  The ids by scope. Null for one that is refused.
     */
    private function assertScopes(User $user, array $expected): void
    {
        $this->signIn($user);

        foreach ($expected as $scope => $ids) {
            $response = $this->getJson(self::REPORTS."?scope={$scope}");
            $ids === null ? $response->assertForbidden() : $response->assertOk();

            if ($ids !== null) {
                $this->assertEqualsCanonicalizing($ids, $response->json('data.*.id'), $scope);
            }
        }
    }
}
