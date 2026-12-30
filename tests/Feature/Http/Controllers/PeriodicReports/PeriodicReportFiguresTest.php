<?php

namespace Tests\Feature\Http\Controllers\PeriodicReports;

use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Enums\ReportKind;
use App\Models\PeriodicReport;
use App\Models\Visit;

/**
 * What a report works out by itself, and what the reports give the scores.
 */
class PeriodicReportFiguresTest extends PeriodicReportTestCase
{
    public function test_the_team_is_measured_by_its_tasks_and_its_days_or_reports(): void
    {
        $supervisor = $this->supervisor();
        $rep = $this->repOf($this->scientificManager);
        $this->repOf($supervisor, 'رامي');
        $this->tasks($rep, 1, 4);
        // A full day, a short one, and the others of the month without any.
        $this->workedDay($rep, '2027-02-01');
        $this->workedDay($rep, '2027-02-02', 2);
        $this->draftOf($supervisor, periodStart: '2027-01-01')->update(['deadline_at' => '2027-02-03 20:59:59', 'first_submitted_at' => '2027-02-03 20:59:59']);

        $report = $this->draftOf($this->scientificManager);
        $this->signIn($this->scientificManager);
        $rows = $this->getJson(self::REPORTS."/{$report->id}")->assertOk()->assertJsonCount(2, 'data.team_evaluation')->json('data.team_evaluation');
        $team = array_combine(array_map(fn (array $row): int => $row['user']['id'], $rows), $rows);

        $this->assertEquals(25, $team[$rep->id]['tasks_auto']);
        // February has 24 days that are not Fridays.
        $this->assertEquals(round(100 / 24, 2), $team[$rep->id]['commitment_auto']);
        $this->assertNull($team[$supervisor->id]['tasks_auto']);
        $this->assertEquals(100, $team[$supervisor->id]['commitment_auto']);
    }

    public function test_a_quarter_adds_up_its_months_as_they_were_approved(): void
    {
        $this->travelTo('2027-04-10 09:00:00');
        $rep = $this->repOf($this->salesManager);

        foreach (['2027-01' => 10, '2027-02' => 20, '2027-03' => 30] as $month => $visits) {
            $this->plan(Department::ScientificOffice, [$this->target(PlanMetric::Visits, 40)], $month);
            $this->visits($rep, $visits, ['started_at' => "{$month}-15 08:00:00"]);
        }

        $february = $this->draftOf($this->scientificManager);
        $this->reviewed($february, ['executive_summary' => ['summary' => 'جيد', 'failure_reasons' => [['index' => 0, 'reason' => 'سبب']]], 'next_period_targets' => []]);
        $this->decide($february)->assertOk();
        // Of the approved month, so it stays as it was; and of another, so it does not.
        Visit::query()->whereBetween('started_at', ['2027-02-01', '2027-03-01'])->take(5)->update(['verification_status' => 'REJECTED']);
        Visit::query()->where('started_at', '>=', '2027-03-01')->take(5)->update(['verification_status' => 'REJECTED']);

        $quarter = $this->draftOf($this->scientificManager, ReportKind::Quarterly, '2027-01-01');
        $this->signIn($this->scientificManager);
        $this->getJson(self::REPORTS."/{$quarter->id}")->assertOk()
            ->assertJsonPath('data.period_end', '2027-03-31')
            ->assertJsonCount(1, 'data.executive_summary.failures')
            ->assertJsonPath('data.executive_summary.failures.0.target.target', 120)
            ->assertJsonPath('data.executive_summary.failures.0.target.actual', 55)
            ->assertJsonPath('data.head_evaluation.plan_achievement_pct', 45.83)
            ->assertJsonPath('data.next_period_targets', []);
    }

    public function test_a_manager_is_scored_by_the_reports_sent_in_time_and_approved_at_once(): void
    {
        $accountant = $this->accountant();
        $this->travelTo('2027-02-01 09:00:00');
        $first = $this->draftOf($accountant, periodStart: '2027-01-01');
        $this->reviewed($first);
        $this->decide($first)->assertOk();
        $ofSales = $this->draftOf($this->salesManager, periodStart: '2027-01-01');

        // Late, and sent back once.
        $this->travelTo('2027-02-20 09:00:00');
        $targets = ['next_period_targets' => [$this->target(PlanMetric::ManagerVisits, 5)]];
        $this->reviewed($ofSales, $targets);
        $this->decide($ofSales, 'RETURN_FOR_EDIT', ['required_action' => 'وضّح'])->assertOk();
        $this->send($ofSales)->assertOk();
        $this->review($ofSales)->assertOk();
        $this->decide($ofSales)->assertOk();
        // The first of a department does not count, and an optional one never does.
        $this->draftOf($this->scientificManager, periodStart: '2027-01-01')->update(['counts_in_scores' => false]);
        PeriodicReport::factory()->create(['author_id' => $accountant->id]);

        $this->tasks($this->salesManager, 1, 1);
        $this->travelTo('2027-03-10 09:00:00');
        $this->assertIndicators(['reports_on_time' => [100, 20]], $accountant);
        $this->assertIndicators(['report_quality' => [0, 0], 'commitment' => [50, 2.5]], $this->salesManager);
        $this->assertIndicators(['reports_on_time' => null], $this->scientificManager);
    }
}
