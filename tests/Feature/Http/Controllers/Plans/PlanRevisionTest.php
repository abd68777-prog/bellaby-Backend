<?php

namespace Tests\Feature\Http\Controllers\Plans;

use App\Enums\Department;
use App\Enums\ItemType;
use App\Enums\ListKey;
use App\Enums\NotificationType;
use App\Enums\PlanMetric;
use App\Enums\SystemRole;
use App\Models\Agent;
use App\Models\Delegation;
use App\Models\MonthClosing;
use App\Models\MonthlyPlan;
use App\Models\PlanVersion;
use App\Models\Region;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/**
 * The plan has a row for each of two agents, and one for the manager's visits.
 */
class PlanRevisionTest extends PlanTestCase
{
    private const string PLAN = self::PLANS.'/SALES/2027-03';

    private Region $region;

    /** @var array{Agent, Agent} */
    private array $agents;

    private MonthlyPlan $monthlyPlan;

    /** @var list<int> */
    private array $rowIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->region = Region::factory()->create();
        $this->agents = [Agent::factory()->create(), Agent::factory()->create()];
        $this->monthlyPlan = $this->plan(Department::Sales, [$this->sales(0, 100), $this->sales(1, 200), $this->target(PlanMetric::ManagerVisits, 12)]);
        $this->rowIds = $this->getJson(self::PLAN)->json('data.targets.*.row_id');
        $this->signIn($this->salesManager);
    }

    public function test_a_revision_waits_with_all_the_rows_and_changes_nothing_yet(): void
    {
        $added = $this->target(PlanMetric::NewCustomers, 5, ['agent_id' => $this->agents[0]->id, 'region_id' => $this->region->id]);

        $plan = $this->revise([$added, ['row_id' => $this->rowIds[1], 'target' => '150.50'], ['row_id' => $this->rowIds[0], 'target' => 0]])
            ->assertCreated()
            ->assertJsonPath('data.status', 'REVISION_PENDING')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.targets.*.target', [100, 200, 12])
            ->assertJsonPath('data.pending_revision.reason', 'تغيّر السوق')
            ->assertJsonPath('data.pending_revision.requested_by.id', $this->salesManager->id)
            // What was sent in its order, then what was not.
            ->assertJsonPath('data.pending_revision.targets.*.target', [5, 150.5, 0, 12])
            ->assertJsonPath('data.revisions_history', [])
            ->json('data.pending_revision');

        $this->assertSame([$this->rowIds[1], $this->rowIds[0], $this->rowIds[2]], array_slice(array_column($plan['targets'], 'row_id'), 1));
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan_revision.create', 'entity_id' => $plan['id'], 'user_id' => $this->salesManager->id]);
        Notification::assertSentTo($this->executive, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PlanRevisionRequested && $sent->refId === $plan['id']);
        Notification::assertCount(1);
        $this->revise([['row_id' => $this->rowIds[0], 'target' => 5]])->assertConflict()->assertJsonPath('code', 'revision_pending');
    }

    public function test_an_approved_revision_is_the_next_version(): void
    {
        $id = $this->pending([['row_id' => $this->rowIds[0], 'target' => 0], ['row_id' => $this->rowIds[1], 'target' => 150]]);

        $this->signIn($this->executive);
        $this->decide($id, 'APPROVED')->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.targets.*.row_id', [$this->rowIds[1], $this->rowIds[2]])
            ->assertJsonPath('data.targets.*.target', [150, 12])
            ->assertJsonPath('data.versions.*.version', [1, 2])
            ->assertJsonPath('data.versions.1.reason', 'تغيّر السوق')
            ->assertJsonPath('data.pending_revision', null)
            ->assertJsonPath('data.revisions_history.0.status', 'APPROVED');

        // The first version is as it was.
        $this->assertSame(['100.00', '200.00', '12.00'], $this->monthlyPlan->versions()->firstOrFail()->targets->pluck('target')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan_revision.decide', 'entity_id' => $id, 'on_behalf_of_id' => null]);
        Notification::assertSentTo($this->salesManager, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::PlanRevisionDecided);
        $this->decide($id, 'REJECTED', 'لا')->assertConflict()->assertJsonPath('code', 'already_decided')->assertJsonPath('current_status', 'APPROVED');

        // A row that was removed is not in the plan any more, but the like of it may be added.
        $this->signIn($this->salesManager);
        $this->revise([['row_id' => $this->rowIds[0], 'target' => 5]])->assertUnprocessable()->assertJsonValidationErrors('targets.0.row_id');
        $this->revise([$this->sales(0, 70)])->assertCreated()->assertJsonPath('data.pending_revision.targets.*.target', [70, 150, 12]);
    }

    public function test_a_rejected_revision_stays_in_the_history(): void
    {
        $id = $this->pending([['row_id' => $this->rowIds[0], 'target' => 50]]);

        $this->signIn($this->executive);
        $this->decide($id, 'REJECTED')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->decide($id, 'REJECTED', 'الهدف ثابت')->assertOk()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.targets.*.target', [100, 200, 12])
            ->assertJsonPath('data.versions.*.version', [1])
            ->assertJsonPath('data.revisions_history.0.status', 'REJECTED')
            ->assertJsonPath('data.revisions_history.0.decision_reason', 'الهدف ثابت');

        $this->signIn($this->salesManager);
        $this->revise([['row_id' => $this->rowIds[0], 'target' => 60]])->assertCreated();
    }

    public function test_only_the_department_asks_and_only_the_executive_decides(): void
    {
        $change = [['row_id' => $this->rowIds[0], 'target' => 50]];
        $id = $this->pending($change);
        $this->decide($id, 'APPROVED')->assertForbidden();

        foreach ([$this->executive, $this->scientificManager] as $user) {
            $this->signIn($user);
            $this->revise($change)->assertForbidden();
        }

        $this->decide($id, 'APPROVED')->assertForbidden();
        Auth::forgetGuards();
        $this->revise($change)->assertUnauthorized();
        $this->decide($id, 'APPROVED')->assertUnauthorized();
    }

    public function test_a_plan_or_a_revision_that_is_not_there_receives_a_404(): void
    {
        $this->postJson(self::PLANS.'/SALES/2027-04/revisions', ['reason' => 'سبب', 'targets' => [$this->sales(0, 5)]])->assertNotFound();
        $id = $this->pending([['row_id' => $this->rowIds[0], 'target' => 50]]);
        $this->plan(Department::Accounting, []);

        $this->signIn($this->executive);
        $this->decide(999, 'APPROVED')->assertNotFound();
        // The first version is not a revision, and this one is not of accounting.
        $this->decide($this->monthlyPlan->versions()->firstOrFail()->id, 'APPROVED')->assertNotFound();
        $this->postJson(self::PLANS."/ACCOUNTING/2027-03/revisions/{$id}/decision", ['decision' => 'APPROVED'])->assertNotFound();
    }

    public function test_targets_that_do_not_fit_the_plan_are_refused(): void
    {
        $regions = ['region_id' => $this->region->id];
        $refused = [
            'targets.0.target' => [
                [$this->target(PlanMetric::NewCustomers, '2.5', ['agent_id' => $this->agents[0]->id, ...$regions])],
                [$this->target(PlanMetric::NewCustomers, 0, ['agent_id' => $this->agents[0]->id, ...$regions])],
                [['row_id' => $this->rowIds[0], 'target' => -1]],
                [['row_id' => $this->rowIds[0], 'target' => '1.234']],
                [['row_id' => $this->rowIds[0]]],
            ],
            'targets.0.metric' => [[$this->target(PlanMetric::Visits, 5)], [['target' => 5, 'type' => 'SALES']], [['row_id' => $this->rowIds[0], 'metric' => 'NEW_CUSTOMERS', 'target' => 5]]],
            'targets.0.type' => [[[...$this->sales(0, 5), 'type' => 'VISITS']]],
            'targets.0.agent_id' => [
                [$this->target(PlanMetric::SalesValue, 5, $regions)],
                [$this->target(PlanMetric::SalesValue, 5, ['agent_id' => Agent::factory()->create(['is_active' => false])->id, ...$regions])],
                [['row_id' => $this->rowIds[0], 'agent_id' => $this->agents[1]->id, 'target' => 5]],
                [$this->target(PlanMetric::ItemSalesValue, 5, ['item_id' => $this->item('حليب')->id, 'agent_id' => $this->agents[0]->id])],
            ],
            'targets.0.item_id' => [[$this->target(PlanMetric::ItemSalesValue, 5, ['item_id' => $this->item('عينة', ItemType::Sample)->id])]],
            'targets.0.row_id' => [[['row_id' => 999, 'target' => 5]]],
            // The same twice, and the visits of a region beside those of all.
            'targets.0' => [[$this->sales(0, 5)], [$this->target(PlanMetric::ManagerVisits, 5, $regions)]],
            'targets.1' => [[$this->target(PlanMetric::ItemSalesValue, 5, ['item_id' => $id = $this->item('كريم')->id]), $this->target(PlanMetric::ItemSalesValue, 6, ['item_id' => $id])]],
            'targets.1.row_id' => [[['row_id' => $this->rowIds[0], 'target' => 5], ['row_id' => $this->rowIds[0], 'target' => 6]]],
            // Nothing changes.
            'targets' => [[], [['row_id' => $this->rowIds[0], 'target' => '100.00']]],
        ];

        foreach ($refused as $field => $cases) {
            foreach ($cases as $targets) {
                $this->revise($targets)->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }

        $this->postJson(self::PLAN.'/revisions', ['targets' => [['row_id' => $this->rowIds[0], 'target' => 5]]])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame(1, PlanVersion::query()->count());
    }

    public function test_a_row_is_replaced_by_its_parts(): void
    {
        $this->revise([['row_id' => $this->rowIds[2], 'target' => 0], $this->target(PlanMetric::ManagerVisits, 7, ['region_id' => $this->region->id])])
            ->assertCreated()
            ->assertJsonPath('data.pending_revision.targets.*.target', [0, 7, 100, 200]);
    }

    public function test_a_category_is_planned_whole_or_by_specialty(): void
    {
        $type = $this->entry(ListKey::VisitPointTypes, 'عيادة')->id;
        [$children, $heart] = [$this->entry(ListKey::Specialties, 'أطفال')->id, $this->entry(ListKey::Specialties, 'قلب')->id];
        $this->plan(Department::ScientificOffice, [$this->target(PlanMetric::CategoryVisits, 5, ['visit_point_type_id' => $type, 'specialty_id' => $children])]);
        $this->signIn($this->scientificManager);
        $revise = fn (array $dimensions) => $this->postJson(self::PLANS.'/SCIENTIFIC_OFFICE/2027-03/revisions', [
            'reason' => 'سبب', 'targets' => [$this->target(PlanMetric::CategoryVisits, 5, ['visit_point_type_id' => $type, ...$dimensions])],
        ]);

        $revise([])->assertUnprocessable()->assertJsonValidationErrors('targets.0');
        $revise(['specialty_id' => $children])->assertUnprocessable()->assertJsonValidationErrors('targets.0');
        $revise(['specialty_id' => $heart])->assertCreated();
    }

    public function test_it_is_asked_for_until_the_month_ends_and_decided_until_it_is_closed(): void
    {
        $change = [['row_id' => $this->rowIds[0], 'target' => 50]];
        // The last instant of March in Damascus.
        $this->travelTo('2027-03-31 20:59:59');
        $id = $this->pending($change);
        $this->travelTo('2027-03-31 21:00:00');
        $this->revise($change)->assertUnprocessable()->assertJsonValidationErrors('month');

        MonthClosing::query()->updateOrCreate(['month' => self::THIS_MONTH], ['closed_at' => now()]);
        $this->signIn($this->executive);
        $this->decide($id, 'APPROVED')->assertConflict()->assertJsonPath('code', 'month_closed');
        $this->decide($id, 'REJECTED', 'أُغلق الشهر')->assertOk()->assertJsonPath('data.version', 1);
    }

    public function test_a_plan_of_the_month_to_come_may_be_revised(): void
    {
        $this->plan(Department::Sales, [$this->sales(0, 100)], '2027-04');

        $this->postJson(self::PLANS.'/SALES/2027-04/revisions', ['reason' => 'سبب', 'targets' => [$this->sales(1, 5)]])->assertCreated();
    }

    public function test_a_delegate_decides_on_all_but_their_own(): void
    {
        $delegate = $this->person(SystemRole::Monitoring, 'نور');
        $delegation = Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-11']);
        $id = $this->pending([['row_id' => $this->rowIds[0], 'target' => 50]]);
        Notification::assertSentTo([$this->executive, $delegate], UserNotification::class);

        $this->signIn($delegate);
        $this->getJson('/api/v1/me/pending-decisions?kind=PLAN_REVISION')->assertOk()
            ->assertJsonPath('data.0.ref_id', $id)
            ->assertJsonPath('data.0.screen', 'G16')
            ->assertJsonPath('data.0.title', 'تعديل خطة: المبيعات · 2027-03')
            ->assertJsonPath('data.0.meta', ['department' => 'SALES', 'month' => '2027-03']);
        $this->decide($id, 'APPROVED')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'plan_revision.decide', 'user_id' => $delegate->id, 'on_behalf_of_id' => $this->executive->id]);

        $delegation->forceFill(['delegate_id' => $this->salesManager->id])->save();
        $this->signIn($this->salesManager);
        $id = $this->pending([['row_id' => $this->rowIds[0], 'target' => 60]]);
        $this->getJson('/api/v1/me/pending-decisions?kind=PLAN_REVISION')->assertOk()->assertJsonCount(0, 'data');
        $this->decide($id, 'APPROVED')->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
    }

    public function test_the_head_and_whoever_asked_are_told_of_the_decision(): void
    {
        $asker = User::factory()->withRole(SystemRole::SalesManager)->create(['department' => Department::Sales]);
        $this->signIn($asker);
        $id = $this->pending([['row_id' => $this->rowIds[0], 'target' => 50]]);
        $this->signIn($this->executive);
        Notification::fake();

        $this->decide($id, 'APPROVED')->assertOk();

        Notification::assertSentTo([$this->salesManager, $asker], UserNotification::class);
        Notification::assertCount(2);
    }

    /**
     * @return array<string, mixed>
     */
    private function sales(int $agent, int|string $target): array
    {
        return $this->target(PlanMetric::SalesValue, $target, ['agent_id' => $this->agents[$agent]->id, 'region_id' => $this->region->id]);
    }

    /**
     * @param  list<array<string, mixed>>  $targets
     * @return TestResponse<Response>
     */
    private function revise(array $targets): TestResponse
    {
        return $this->postJson(self::PLAN.'/revisions', ['targets' => $targets, 'reason' => 'تغيّر السوق']);
    }

    /**
     * @param  list<array<string, mixed>>  $targets
     */
    private function pending(array $targets): int
    {
        return $this->revise($targets)->assertCreated()->json('data.pending_revision.id');
    }

    /**
     * @return TestResponse<Response>
     */
    private function decide(int $id, string $decision, ?string $reason = null): TestResponse
    {
        return $this->postJson(self::PLAN."/revisions/{$id}/decision", ['decision' => $decision, 'reason' => $reason]);
    }
}
