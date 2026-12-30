<?php

namespace Tests\Feature\Http\Controllers\PeriodicReports;

use App\Enums\Department;
use App\Enums\ExecReportDecision;
use App\Enums\NotificationType;
use App\Enums\PlanMetric;
use App\Enums\SystemRole;
use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Models\DepartmentRequest;
use App\Models\MonthClosing;
use App\Models\MonthlyPlan;
use App\Models\PlanRow;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A report from its sending to what its approval sets going.
 */
class PeriodicReportCycleTest extends PeriodicReportTestCase
{
    public function test_a_report_is_not_sent_without_what_it_must_say(): void
    {
        $this->plan(Department::ScientificOffice, [$this->target(PlanMetric::Visits, 100)], self::MONTH);
        $rep = $this->repOf($this->scientificManager);
        Task::factory()->create(['assignee_id' => $rep->id, 'due_at' => '2027-02-10 09:00:00']);
        $report = $this->draftOf($this->scientificManager);
        $this->write($report, [
            'risks' => [['text' => 'خطر']], 'needs_from_departments' => [['to_department' => 'IT']], 'next_period_plan' => [['title' => 'بند']],
            'next_period_targets' => [['row_id' => PlanRow::query()->sole()->id, 'target' => 0]],
        ])->assertOk();

        $this->send($report, false)->assertUnprocessable()->assertJsonPath('code', 'declaration_required')->assertJsonValidationErrors('declaration_confirmed');
        $errors = $this->send($report)->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->json('errors');
        $this->assertEqualsCanonicalizing([
            'executive_summary.summary', 'executive_summary.failures.0.reason',
            'overdue_work.0.reason', 'overdue_work.0.action', 'overdue_work.0.new_due',
            'risks.0.probability', 'risks.0.impact', 'needs_from_departments.0.description',
            'team_evaluation.0.quality', 'team_evaluation.0.productivity', 'team_evaluation.0.overall',
            'next_period_plan.0.responsible_id', 'next_period_plan.0.due_date', 'next_period_targets',
        ], array_keys($errors));
        $this->assertDatabaseCount('periodic_report_versions', 0);
    }

    public function test_a_sent_report_keeps_its_figures(): void
    {
        $this->plan(Department::ScientificOffice, [$this->target(PlanMetric::Visits, 100)], self::MONTH);
        $rep = $this->repOf($this->salesManager);
        $this->visits($rep, 40);
        $report = $this->draftOf($this->scientificManager);
        $this->write($report, ['executive_summary' => ['summary' => 'شهر جيد', 'failure_reasons' => [['index' => 0, 'reason' => 'عطلة طويلة']]]])->assertOk();

        $this->send($report)->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.current_version', 1)
            ->assertJsonPath('data.on_time', true)
            ->assertJsonPath('data.declaration_confirmed', true)
            ->assertJsonPath('data.monitoring_review.received_at', '2027-03-10T09:00:00Z')
            ->assertJsonPath('data.monitoring_review.is_complete', null);
        Notification::assertSentTo($this->monitor, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PeriodicReportSubmitted && $sent->refId === $report->id);
        $this->write($report, ['cooperation' => 'ممتاز'])->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->send($report)->assertConflict();

        Visit::query()->take(10)->update(['verification_status' => 'REJECTED']);
        $this->getJson(self::REPORTS."/{$report->id}")->assertOk()
            ->assertJsonPath('data.executive_summary.failures.0.target.actual', 40)
            ->assertJsonPath('data.executive_summary.failures.0.reason', 'عطلة طويلة')
            ->assertJsonPath('data.head_evaluation.plan_achievement_pct', 40);
    }

    public function test_a_returned_report_is_sent_again_as_another_version(): void
    {
        $logistics = $this->person(SystemRole::Logistics, 'جاد', ['department' => Department::Logistics, 'is_department_head' => true]);
        $report = $this->reviewed($this->draftOf($this->scientificManager), ['needs_from_departments' => [['to_department' => 'LOGISTICS', 'description' => 'عينات', 'due_date' => '2027-03-20']]]);
        $request = DepartmentRequest::query()->sole();
        $this->assertSame([Department::ScientificOffice, Department::Logistics, $report->id, 'عينات', '2027-03-20'], [$request->from_department, $request->to_department, $request->source_report_id, $request->description, $request->due_date?->toDateString()]);
        Notification::assertSentTo($logistics, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::DepartmentRequestNew && $sent->refId === $request->id);

        $this->decide($report, 'RETURN_FOR_EDIT')->assertUnprocessable()->assertJsonValidationErrors('required_action');
        $this->decide($report, 'RETURN_FOR_EDIT', ['required_action' => 'وضّح السبب'])->assertOk()
            ->assertJsonPath('data.status', 'RETURNED')
            ->assertJsonPath('data.executive_decision.decision', 'RETURN_FOR_EDIT')
            ->assertJsonPath('data.executive_decision.required_action', 'وضّح السبب');
        Notification::assertSentTo($this->scientificManager, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PeriodicReportDecided);
        $this->assertDatabaseCount('monthly_plans', 0);

        $sent = ['request_id' => $request->id, 'to_department' => 'LOGISTICS', 'description' => 'عينات', 'due_date' => '2027-03-20'];
        $this->write($report, ['needs_from_departments' => [[...$sent, 'description' => 'عينات أكثر']]])->assertUnprocessable()->assertJsonValidationErrors('needs_from_departments.0');
        $this->write($report, ['executive_summary' => ['summary' => 'شهر أوضح'], 'needs_from_departments' => [$sent, ['to_department' => 'IT', 'description' => 'جهاز']]])->assertOk();
        // Leaving it out does not take back what was asked.
        $this->write($report, ['needs_from_departments' => [['to_department' => 'IT', 'description' => 'جهاز']]])->assertOk()->assertJsonPath('data.needs_from_departments.0.request_id', $request->id);

        $this->travelTo('2027-03-20 09:00:00');
        $this->send($report)->assertOk()
            ->assertJsonPath('data.current_version', 2)
            ->assertJsonPath('data.status', 'SUBMITTED')
            // By the first time it was sent.
            ->assertJsonPath('data.on_time', true)
            ->assertJsonPath('data.executive_decision', null);
        $this->assertDatabaseCount('department_requests', 2);

        $this->getJson(self::REPORTS."/{$report->id}/versions")->assertOk()
            ->assertJsonPath('data.*.version', [1, 2])
            ->assertJsonPath('data.*.snapshot.executive_summary.summary', ['شهر جيد', 'شهر أوضح'])
            ->assertJsonPath('data.*.snapshot.status', ['RETURNED', 'SUBMITTED'])
            ->assertJsonPath('data.0.snapshot.executive_decision.required_action', 'وضّح السبب')
            ->assertJsonPath('data.0.snapshot.monitoring_review.is_complete', true)
            ->assertJsonPath('data.1.snapshot.executive_decision', null);
    }

    public function test_monitoring_says_what_is_wrong(): void
    {
        $report = $this->draftOf($this->scientificManager);
        $this->review($report)->assertConflict()->assertJsonPath('code', 'invalid_status');
        $this->write($report, ['executive_summary' => ['summary' => 'جيد'], 'next_period_targets' => [$this->target(PlanMetric::Visits, 5)]]);
        $this->send($report)->assertOk();
        $this->decide($report)->assertConflict()->assertJsonPath('code', 'invalid_status')->assertJsonPath('current_status', 'SUBMITTED');

        $this->postJson(self::REPORTS."/{$report->id}/review", ['is_complete' => true, 'needs_verification' => false])->assertForbidden();
        $this->review($report, ['is_complete' => false, 'needs_verification' => false])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->review($report, ['is_complete' => true, 'needs_verification' => true])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->review($report, ['is_complete' => true, 'needs_verification' => true, 'notes' => 'راجعوا الزيارات'])->assertOk()
            ->assertJsonPath('data.status', 'REVIEWED')
            ->assertJsonPath('data.monitoring_review.notes', 'راجعوا الزيارات')
            ->assertJsonPath('data.monitoring_review.reviewed_by.id', $this->monitor->id);
        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PeriodicReportReviewed);
        $this->review($report)->assertConflict();
    }

    public function test_monitorings_own_report_goes_straight_to_the_executive(): void
    {
        $report = $this->draftOf($this->monitor);
        $this->write($report, ['executive_summary' => ['summary' => 'جيد']])->assertOk();
        $this->send($report)->assertOk()->assertJsonPath('data.status', 'REVIEWED')->assertJsonPath('data.monitoring_review', null);
        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PeriodicReportReviewed);
        $this->decide($report)->assertOk()->assertJsonPath('data.status', 'APPROVED')->assertJsonPath('data.monitoring_review', null);
    }

    public function test_an_approval_gives_out_the_work_and_makes_the_plan(): void
    {
        $this->plan(Department::ScientificOffice, [$this->target(PlanMetric::Visits, 100), $this->target(PlanMetric::ManagerVisits, 4)], self::MONTH);
        [$visits, $ofManager] = PlanRow::query()->orderBy('id')->pluck('id')->all();
        $rep = $this->repOf($this->salesManager);
        $member = $this->person(SystemRole::Rep, 'رامي', ['department' => Department::ScientificOffice]);
        $gone = $this->person(SystemRole::Rep, 'وليد', ['department' => Department::ScientificOffice]);
        $this->visits($rep, 100);
        $report = $this->reviewed($this->draftOf($this->scientificManager), [
            'next_period_plan' => [
                ['title' => 'زيارة المشافي', 'responsible_id' => $member->id, 'due_date' => '2027-03-20'],
                ['title' => 'مضى موعده', 'responsible_id' => $member->id, 'due_date' => '2027-03-09'],
                ['title' => 'لرئيس القسم', 'responsible_id' => $this->scientificManager->id, 'due_date' => '2027-03-25'],
                ['title' => 'لمن غادر', 'responsible_id' => $gone->id, 'due_date' => '2027-03-25'],
            ],
            'next_period_targets' => [['row_id' => $visits, 'target' => 120], ['row_id' => $ofManager, 'target' => 0]],
        ]);
        $gone->forceFill(['deactivated_at' => now()])->save();

        $this->decide($report)->assertOk()->assertJsonPath('data.status', 'APPROVED');

        $head = $this->scientificManager->id;
        $this->assertSame([
            ['زيارة المشافي', $head, $member->id, '2027-03-20 20:59:59'],
            // The end of the third work day after it, of which the 12th is not one.
            ['مضى موعده', $head, $member->id, '2027-03-14 20:59:59'],
            ['لرئيس القسم', $this->executive->id, $head, '2027-03-25 20:59:59'],
            ['لمن غادر', $this->executive->id, $head, '2027-03-25 20:59:59'],
        ], Task::query()->where('source', TaskSource::Plan)->where('periodic_report_id', $report->id)->orderBy('id')->get()
            ->map(fn (Task $task): array => [$task->title, $task->assigned_by, $task->assignee_id, $task->due_at->toDateTimeString()])->all());
        Notification::assertSentTo($member, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::TaskAssigned);

        $this->getJson(self::PLANS.'/SCIENTIFIC_OFFICE/2027-03')->assertOk()
            ->assertJsonPath('data.source_report_id', $report->id)
            ->assertJsonPath('data.targets.*.target', [120]);
        $this->decide($report, 'RETURN_FOR_EDIT', ['required_action' => 'لا'])->assertConflict()
            ->assertJsonPath('code', 'already_decided')->assertJsonPath('current_status', 'APPROVED')->assertJsonPath('decided_by.id', $this->executive->id);
        $this->assertDatabaseCount('tasks', 4);
    }

    public function test_the_plan_of_a_month_closed_already_is_kept(): void
    {
        $report = $this->draftOf($this->scientificManager, periodStart: '2027-01-01');
        $this->reviewed($report);
        MonthClosing::factory()->create(['month' => '2027-02']);

        $this->decide($report)->assertOk();
        $this->assertNotNull(MonthlyPlan::findFor(Department::ScientificOffice, '2027-02'));
    }

    /**
     * @param  array<string, string>  $more
     */
    #[DataProvider('followUps')]
    public function test_a_follow_up_is_the_heads_task_of_the_executive(array $more, string $dueAt): void
    {
        $report = $this->reviewed($this->draftOf($this->scientificManager));
        $this->decide($report, 'APPROVE_WITH_FOLLOW_UP')->assertUnprocessable()->assertJsonValidationErrors('required_action');
        $this->decide($report, 'APPROVE_WITH_FOLLOW_UP', ['required_action' => 'ارفع خطة تدريب', ...$more])->assertOk()
            ->assertJsonPath('data.executive_decision.required_action_due', $more['required_action_due'] ?? null);

        $task = Task::query()->sole();
        $this->assertSame([TaskSource::FollowUp, $this->executive->id, $this->scientificManager->id, 'ارفع خطة تدريب', $dueAt], [$task->source, $task->assigned_by, $task->assignee_id, $task->description, $task->due_at->toDateTimeString()]);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function followUps(): array
    {
        return [
            'with a day' => [['required_action_due' => '2027-03-18'], '2027-03-18 20:59:59'],
            'without one' => [[], '2027-03-14 20:59:59'],
        ];
    }

    public function test_the_day_of_a_follow_up_is_to_come_and_of_nothing_else(): void
    {
        $report = $this->reviewed($this->draftOf($this->scientificManager));
        $this->decide($report, 'APPROVE_WITH_FOLLOW_UP', ['required_action' => 'تابع', 'required_action_due' => '2027-03-09'])->assertUnprocessable()->assertJsonValidationErrors('required_action_due');
        $this->decide($report, 'APPROVE', ['required_action_due' => '2027-03-20'])->assertUnprocessable()->assertJsonValidationErrors('required_action_due');
        $this->decide($report, 'APPROVE_WITH_ADMIN_DECISION')->assertUnprocessable()->assertJsonValidationErrors('admin_decision');
    }

    #[DataProvider('decisions')]
    public function test_each_decision_ends_in_a_status(ExecReportDecision $decision, string $status): void
    {
        $report = $this->reviewed($this->draftOf($this->accountant()));

        $this->decide($report, $decision->value, ['required_action' => 'إجراء', 'admin_decision' => 'مكافأة', 'notes' => 'ملاحظة'])->assertOk()
            ->assertJsonPath('data.status', $status)
            ->assertJsonPath('data.executive_decision.notes', 'ملاحظة');
    }

    /**
     * @return array<string, array{ExecReportDecision, string}>
     */
    public static function decisions(): array
    {
        $returns = [ExecReportDecision::ReturnForEdit, ExecReportDecision::RequestInfo];
        $cases = [];

        foreach (ExecReportDecision::cases() as $decision) {
            $cases[$decision->value] = [$decision, in_array($decision, $returns, true) ? 'RETURNED' : 'APPROVED'];
        }

        return $cases;
    }

    public function test_a_delegate_decides_but_on_their_own_department(): void
    {
        $this->delegateOf($this->executive, $this->scientificManager);
        $own = $this->reviewed($this->draftOf($this->scientificManager));
        $other = $this->reviewed($this->draftOf($this->accountant()), ['next_period_plan' => [['title' => 'بند', 'responsible_id' => User::query()->where('name', 'هبة')->sole()->id, 'due_date' => '2027-03-20']]]);

        $this->signIn($this->scientificManager);
        $this->getJson('/api/v1/me/pending-decisions?kind=PERIODIC_REPORT')->assertOk()
            ->assertJsonPath('data.*.ref_id', [$other->id])
            ->assertJsonPath('data.0.meta', ['department' => 'ACCOUNTING', 'kind' => 'MONTHLY', 'period_start' => '2027-02-01', 'period_end' => '2027-02-28']);
        $this->getJson(self::REPORTS.'?scope=to_decide')->assertOk()->assertJsonPath('data.*.id', [$other->id]);

        $this->decide($own, decider: $this->scientificManager)->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        $this->decide($other, decider: $this->scientificManager)->assertOk()
            ->assertJsonPath('data.executive_decision.decided_by.id', $this->scientificManager->id)
            ->assertJsonPath('data.executive_decision.on_behalf_of.id', $this->executive->id);
        // The executive's, whoever decided for them.
        $this->assertSame($this->executive->id, Task::query()->sole()->assigned_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'periodic_report.decide', 'entity_id' => $other->id, 'on_behalf_of_id' => $this->executive->id]);

        $this->signIn($this->executive);
        $this->getJson('/api/v1/me/pending-decisions?kind=PERIODIC_REPORT')->assertOk()->assertJsonPath('data.*.ref_id', [$own->id]);
    }

    public function test_what_a_head_did_of_their_plan_waits_for_the_executive_or_the_delegate(): void
    {
        $this->delegateOf($this->executive, $this->scientificManager);
        $accountant = $this->accountant();
        [$own, $other] = array_map(function (User $assignee): Task {
            $task = Task::factory()->create(['source' => TaskSource::Plan, 'status' => TaskStatus::Submitted, 'assigned_by' => $this->executive->id, 'assignee_id' => $assignee->id, 'due_at' => '2027-03-20 09:00:00']);
            TaskSubmission::factory()->for($task)->create();

            return $task;
        }, [$this->scientificManager, $accountant]);
        $handedIn = Task::factory()->create(['status' => TaskStatus::Submitted, 'assigned_by' => $this->executive->id, 'assignee_id' => $accountant->id]);
        TaskSubmission::factory()->for($handedIn)->create();
        $url = fn (Task $task): string => "/api/v1/tasks/{$task->id}/submissions/{$task->submissions()->sole()->id}/decision";

        $this->signIn($this->executive);
        $this->assertEqualsCanonicalizing([$own->id, $other->id], $this->getJson('/api/v1/me/pending-decisions?kind=PLAN_ITEM_TASK')->assertOk()->json('data.*.ref_id'));

        $this->signIn($this->scientificManager);
        $this->getJson('/api/v1/me/pending-decisions?kind=PLAN_ITEM_TASK')->assertOk()->assertJsonPath('data.*.ref_id', [$other->id]);
        $this->postJson($url($own), ['decision' => 'ACCEPTED'])->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        // Any other task of the executive's is not a delegate's to see.
        $this->postJson($url($handedIn), ['decision' => 'ACCEPTED'])->assertNotFound();
        $this->postJson($url($other), ['decision' => 'ACCEPTED'])->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->assertDatabaseHas('audit_logs', ['action' => 'task_submission.decide', 'user_id' => $this->scientificManager->id, 'on_behalf_of_id' => $this->executive->id]);
    }
}
