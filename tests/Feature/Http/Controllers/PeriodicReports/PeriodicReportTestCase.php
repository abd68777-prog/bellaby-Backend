<?php

namespace Tests\Feature\Http\Controllers\PeriodicReports;

use App\Actions\SavePeriodicReport;
use App\Enums\Department;
use App\Enums\PlanMetric;
use App\Enums\ReportKind;
use App\Enums\SystemRole;
use App\Models\Delegation;
use App\Models\PeriodicReport;
use App\Models\User;
use App\Support\PeriodicReports\ReportAuthors;
use App\Support\PeriodicReports\ReportSections;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Controllers\Plans\PlanTestCase;

/**
 * Today is Wednesday 2027-03-10, and the reports are of February. The
 * scientific manager's targets are of visits, which are the simplest to make.
 */
abstract class PeriodicReportTestCase extends PlanTestCase
{
    protected const string REPORTS = '/api/v1/periodic-reports';

    protected User $monitor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monitor = $this->person(SystemRole::Monitoring, 'منى', ['department' => Department::Monitoring, 'is_department_head' => true]);
        // A list leaves the sections out, and a version who may be given work.
        $this->withoutContractFields(...array_map(fn (string $section): string => "data.*.{$section}", [...ReportSections::NAMES, 'author_department_members']), ...['data.*.snapshot.author_department_members']);
    }

    /**
     * A mandatory draft, as the job of the night opens it.
     */
    protected function draftOf(User $author, ReportKind $kind = ReportKind::Monthly, string $periodStart = '2027-02-01'): PeriodicReport
    {
        $ownership = app(ReportAuthors::class)->ownershipOf($author);
        $this->assertNotNull($ownership);
        $report = app(SavePeriodicReport::class)->createMandatory($author, $ownership['department'], $ownership['supervisor_id'], $kind, CarbonImmutable::parse($periodStart));
        $this->assertNotNull($report);

        return $report;
    }

    protected function accountant(): User
    {
        return $this->person(SystemRole::Accounting, 'هبة', ['department' => Department::Accounting, 'is_department_head' => true]);
    }

    protected function supervisor(): User
    {
        return $this->person(SystemRole::Supervisor, 'سامر', ['department' => Department::ScientificOffice, 'manager_id' => $this->scientificManager->id]);
    }

    protected function repOf(User $manager, string $name = 'عمر'): User
    {
        return $this->person(SystemRole::Rep, $name, ['department' => $manager->department, 'manager_id' => $manager->id]);
    }

    protected function delegateOf(User $delegator, User $delegate): void
    {
        Delegation::factory()->create(['delegator_id' => $delegator->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-20']);
    }

    /**
     * @param  array<string, mixed>  $sections
     * @return TestResponse<Response>
     */
    protected function write(PeriodicReport $report, array $sections): TestResponse
    {
        $this->signIn($report->author);

        return $this->patchJson(self::REPORTS."/{$report->id}", $sections);
    }

    /**
     * @return TestResponse<Response>
     */
    protected function send(PeriodicReport $report, bool $isDeclared = true): TestResponse
    {
        $this->signIn($report->author);

        return $this->postJson(self::REPORTS."/{$report->id}/submit", ['declaration_confirmed' => $isDeclared]);
    }

    /**
     * @param  array<string, mixed>  $review
     * @return TestResponse<Response>
     */
    protected function review(PeriodicReport $report, array $review = ['is_complete' => true, 'needs_verification' => false]): TestResponse
    {
        $this->signIn($this->monitor);

        return $this->postJson(self::REPORTS."/{$report->id}/review", $review);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return TestResponse<Response>
     */
    protected function decide(PeriodicReport $report, string $decision = 'APPROVE', array $more = [], ?User $decider = null): TestResponse
    {
        $this->signIn($decider ?? $this->executive);

        return $this->postJson(self::REPORTS."/{$report->id}/decision", ['decision' => $decision, ...$more]);
    }

    /**
     * Writes the least a report needs, and sends it up to the decision.
     *
     * @param  array<string, mixed>  $sections
     */
    protected function reviewed(PeriodicReport $report, array $sections = []): PeriodicReport
    {
        $targets = $report->setsPlan() ? ['next_period_targets' => [$this->target(PlanMetric::Visits, 200)]] : [];
        $this->write($report, ['executive_summary' => ['summary' => 'شهر جيد'], ...$targets, ...$sections])->assertOk();
        $this->send($report)->assertOk();
        $this->review($report)->assertOk();

        return $report;
    }
}
