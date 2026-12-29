<?php

namespace Tests\Feature\Http\Controllers\Leaves;

use App\Enums\AuditAction;
use App\Enums\FlagRefType;
use App\Enums\FlagStatus;
use App\Enums\FlagType;
use App\Enums\LeaveStatus;
use App\Enums\NotificationType;
use App\Enums\PendingDecisionKind;
use App\Enums\SystemRole;
use App\Enums\UserType;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Delegation;
use App\Models\Flag;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Today is Wednesday 2027-03-10. The employee's manager is the sales manager,
 * whose manager is the executive.
 */
class LeaveControllerTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/leaves';

    private User $executive;

    private User $manager;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->executive = $this->person(SystemRole::Executive, ['name' => 'رنا']);
        $this->manager = $this->person(SystemRole::SalesManager, ['name' => 'مازن', 'manager_id' => $this->executive->id]);
        $this->employee = $this->person(SystemRole::WarehouseWorker, ['name' => 'سامي', 'manager_id' => $this->manager->id]);
        $this->signIn($this->employee);
    }

    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/1/cancel')->assertUnauthorized();
        $this->postJson(self::URL.'/1/decision')->assertUnauthorized();
    }

    public function test_each_action_receives_a_403_without_its_permission(): void
    {
        $this->postJson(self::URL.'/1/decision')->assertForbidden();
        $this->getJson(self::URL.'?scope=all')->assertForbidden();

        $this->signIn($this->person(SystemRole::Agent, ['agent_id' => Agent::factory()->create()->id]));
        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL.'/1/cancel')->assertForbidden();
    }

    public function test_an_agents_account_asks_for_no_leave_whatever_its_role_grants(): void
    {
        $role = Role::create(['name' => 'helper', 'label' => 'Helper', 'platform' => UserType::Web]);
        $role->givePermissionTo('leaves.create');
        $account = User::factory()->create(['agent_id' => Agent::factory()->create()->id]);
        $account->assignRole($role);
        $this->signIn($account);

        $this->ask('2027-03-20', '2027-03-21')->assertForbidden();
    }

    public function test_an_employee_asks_and_the_manager_is_told(): void
    {
        Notification::fake();

        $response = $this->ask('2027-03-11', '2027-03-15', 'سفر')
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.employee.name', 'سامي')
            ->assertJsonPath('data.approver.name', 'مازن')
            ->assertJsonPath('data.calendar_days', 5)
            // Without Friday the 12th.
            ->assertJsonPath('data.working_days', 4)
            ->assertJsonPath('data.decided_by', null)
            ->assertJsonPath('data.absence_flags_to_close', null);

        $id = $response->json('data.id');
        $audit = AuditLog::query()->where('action', AuditAction::LeaveCreate)->sole();
        $this->assertSame($id, (int) $audit->entity_id);
        // Monitoring reads the log and may not read other people's leaves.
        $this->assertArrayNotHasKey('reason', $audit->after);
        $this->assertArrayHasKey('from', $audit->after);
        $this->assertTold($this->manager, NotificationType::LeaveRequested);

        $this->signIn($this->manager);
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()
            ->assertJsonPath('data.0.kind', PendingDecisionKind::Leave->value)
            ->assertJsonPath('data.0.ref_id', $id);
    }

    public function test_fridays_and_holidays_are_not_work_days(): void
    {
        Holiday::factory()->create(['date' => '2027-03-14']);
        // A holiday on a Friday takes nothing more away.
        Holiday::factory()->create(['date' => '2027-03-19']);

        $this->ask('2027-03-11', '2027-03-24')->assertCreated()
            ->assertJsonPath('data.calendar_days', 14)
            ->assertJsonPath('data.working_days', 11);
    }

    public function test_a_past_day_of_this_month_needs_a_reason_and_an_earlier_month_is_refused(): void
    {
        $this->ask('2027-03-01', '2027-03-02')->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->ask('2027-03-01', '2027-03-02', 'مرض')->assertCreated();
        $this->ask('2027-02-28', '2027-02-28', 'مرض')->assertUnprocessable()
            ->assertJsonPath('code', 'leave_before_current_month')
            ->assertJsonValidationErrors(['from']);
    }

    public function test_the_month_ends_at_midnight_in_damascus(): void
    {
        // 01:00 on April the 1st there.
        $this->travelTo('2027-03-31 22:00:00');

        $this->ask('2027-03-31', '2027-03-31', 'x')->assertJsonPath('code', 'leave_before_current_month');
        $this->ask('2027-04-01', '2027-04-01')->assertCreated();
    }

    public function test_a_day_is_taken_once(): void
    {
        $this->leave(['from_date' => '2027-03-20', 'to_date' => '2027-03-22']);
        $this->leave(['from_date' => '2027-03-25', 'to_date' => '2027-03-25', 'status' => LeaveStatus::Rejected]);
        $this->leave(['from_date' => '2027-03-26', 'to_date' => '2027-03-26', 'status' => LeaveStatus::Cancelled]);

        $this->ask('2027-03-22', '2027-03-23')->assertUnprocessable()
            ->assertJsonPath('code', 'leave_overlap')
            ->assertJsonValidationErrors(['from']);
        $this->ask('2027-03-23', '2027-03-26')->assertCreated();
    }

    public function test_the_shape_of_a_request_is_checked(): void
    {
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);
        $this->ask('2027-03-20', '2027-03-19')->assertUnprocessable()->assertJsonValidationErrors(['to']);

        $this->assertDatabaseCount('leaves', 0);
    }

    public function test_the_executive_decides_for_who_has_no_manager_that_can(): void
    {
        $alone = $this->person(SystemRole::Legal);
        // A warehouse worker holds no `leaves.approve`.
        $under = $this->person(SystemRole::Legal, ['manager_id' => $this->employee->id]);
        $left = $this->person(SystemRole::Legal, ['manager_id' => $this->person(SystemRole::Accounting, ['deactivated_at' => now()])->id]);

        foreach ([$alone, $under, $left] as $user) {
            $this->signIn($user);
            $this->ask('2027-03-20', '2027-03-20')->assertCreated()->assertJsonPath('data.approver.id', $this->executive->id);
        }
    }

    public function test_the_executives_own_leave_is_approved_as_it_is_made(): void
    {
        Notification::fake();
        $this->signIn($this->executive);

        $this->ask('2027-03-20', '2027-03-21')->assertCreated()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.approver.id', $this->executive->id)
            ->assertJsonPath('data.decided_by.id', $this->executive->id);

        Notification::assertNothingSent();
    }

    public function test_without_anyone_to_decide_the_request_is_refused(): void
    {
        $this->executive->forceFill(['deactivated_at' => now()])->save();
        $this->manager->forceFill(['deactivated_at' => now()])->save();

        $this->ask('2027-03-20', '2027-03-20')->assertUnprocessable()->assertJsonValidationErrors(['from']);
    }

    public function test_the_manager_approves_once(): void
    {
        Notification::fake();
        $id = $this->leave()->id;
        $this->signIn($this->manager);

        $this->decide($id, 'APPROVED')->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.decided_by.id', $this->manager->id);

        $this->assertTold($this->employee, NotificationType::LeaveDecided);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::LeaveDecide)->count());
        $this->decide($id, 'REJECTED', 'x')->assertConflict()
            ->assertJsonPath('code', 'already_decided')
            ->assertJsonPath('decided_by.id', $this->manager->id);
    }

    public function test_refusing_needs_a_reason(): void
    {
        $id = $this->leave()->id;
        $this->signIn($this->manager);

        $this->decide($id, 'REJECTED')->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->decide($id, 'REJECTED', 'ضغط عمل')->assertOk()->assertJsonPath('data.decision_reason', 'ضغط عمل');
    }

    public function test_a_cancelled_leave_is_not_decided_and_says_who_cancelled_it(): void
    {
        $id = $this->leave()->id;
        $this->postJson(self::URL."/{$id}/cancel")->assertOk();
        $this->signIn($this->manager);

        $this->decide($id, 'APPROVED')->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'CANCELLED')
            ->assertJsonPath('changed_by.id', $this->employee->id)
            ->assertJsonPath('changed_at', '2027-03-10T09:00:00.000000Z');
    }

    public function test_cancelling_an_approved_leave_tells_who_approved_it(): void
    {
        Notification::fake();
        $delegate = $this->person(SystemRole::Logistics, ['is_department_head' => true]);
        $pending = $this->leave(['from_date' => '2027-04-01', 'to_date' => '2027-04-01'])->id;
        $approved = $this->leave(['status' => LeaveStatus::Approved, 'decided_by' => $delegate->id])->id;

        $this->postJson(self::URL."/{$pending}/cancel")->assertOk();
        Notification::assertNothingSent();

        $this->postJson(self::URL."/{$approved}/cancel")->assertOk();

        $this->assertTold($this->manager, NotificationType::LeaveCancelled);
        $this->assertTold($delegate, NotificationType::LeaveCancelled);
        Notification::assertCount(2);
    }

    public function test_the_executive_cancelling_their_own_tells_nobody(): void
    {
        Notification::fake();
        $this->signIn($this->executive);
        $id = $this->ask('2027-03-20', '2027-03-21')->assertCreated()->json('data.id');

        $this->postJson(self::URL."/{$id}/cancel")->assertOk();

        Notification::assertNothingSent();
    }

    public function test_only_who_may_decide_finds_the_leave(): void
    {
        $id = $this->leave()->id;
        $this->signIn($this->person(SystemRole::Logistics));

        $this->decide($id, 'APPROVED')->assertNotFound();
    }

    public function test_nobody_decides_on_their_own_leave(): void
    {
        $own = $this->leave(['user_id' => $this->manager->id, 'approver_id' => $this->executive->id])->id;
        $this->signIn($this->manager);

        $this->decide($own, 'APPROVED')->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
    }

    public function test_a_delegate_decides_for_the_executive_but_not_on_a_department_head(): void
    {
        Notification::fake();
        $delegate = $this->person(SystemRole::Logistics, ['is_department_head' => true]);
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
        $head = $this->person(SystemRole::Legal, ['is_department_head' => true]);
        $mine = $this->leave(['user_id' => $delegate->id, 'approver_id' => $this->executive->id])->id;
        $ofHead = $this->leave(['user_id' => $head->id, 'approver_id' => $this->executive->id])->id;

        $this->signIn($this->manager);
        $id = $this->ask('2027-03-20', '2027-03-21')->assertCreated()->json('data.id');
        $this->assertTold($delegate, NotificationType::LeaveRequested);

        $this->signIn($delegate);
        $this->assertSame([$id], $this->ids('?scope=to_decide'));
        $this->getJson('/api/v1/me/pending-decisions')->assertOk()->assertJsonCount(1, 'data');
        $this->decide($ofHead, 'APPROVED')->assertNotFound();
        $this->decide($mine, 'APPROVED')->assertForbidden();
        $this->decide($id, 'APPROVED')->assertOk()->assertJsonPath('data.decided_by.id', $delegate->id);

        $this->assertDatabaseHas('leaves', ['id' => $id, 'on_behalf_of_id' => $this->executive->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::LeaveDecide->value, 'on_behalf_of_id' => $this->executive->id]);
    }

    public function test_the_executive_decides_when_the_approver_no_longer_can(): void
    {
        $id = $this->leave()->id;
        $this->signIn($this->executive);
        $this->decide($id, 'APPROVED')->assertNotFound();

        $this->manager->forceFill(['deactivated_at' => now()])->save();

        $this->assertSame([$id], $this->ids('?scope=to_decide'));
        $this->decide($id, 'APPROVED')->assertOk()->assertJsonPath('data.decided_by.id', $this->executive->id);
        $this->assertDatabaseHas('leaves', ['id' => $id, 'on_behalf_of_id' => null]);
    }

    public function test_what_falls_to_the_executive_reaches_their_delegate(): void
    {
        $delegate = $this->person(SystemRole::Logistics, ['is_department_head' => true]);
        Delegation::factory()->create(['delegator_id' => $this->executive->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);
        $id = $this->leave()->id;
        $this->leave(['user_id' => $this->person(SystemRole::Legal, ['is_department_head' => true])->id]);
        $this->manager->forceFill(['deactivated_at' => now()])->save();

        $this->signIn($delegate);
        $this->assertSame([$id], $this->ids('?scope=to_decide'));
        $this->decide($id, 'APPROVED')->assertOk();

        $this->assertDatabaseHas('leaves', ['id' => $id, 'decided_by' => $delegate->id, 'on_behalf_of_id' => $this->executive->id]);
    }

    public function test_a_closed_delegate_account_is_not_told(): void
    {
        Notification::fake();
        $delegate = $this->person(SystemRole::Logistics, ['is_department_head' => true, 'deactivated_at' => now()]);
        Delegation::factory()->create(['delegator_id' => $this->manager->id, 'delegate_id' => $delegate->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31']);

        $this->ask('2027-03-20', '2027-03-21')->assertCreated();

        $this->assertTold($this->manager, NotificationType::LeaveRequested);
        Notification::assertNotSentTo($delegate, UserNotification::class);
    }

    public function test_the_employee_takes_back_what_has_not_begun(): void
    {
        $pending = $this->leave(['from_date' => '2027-03-02', 'to_date' => '2027-03-03'])->id;
        $future = $this->leave(['from_date' => '2027-03-20', 'to_date' => '2027-03-21', 'status' => LeaveStatus::Approved])->id;
        $begun = $this->leave(['from_date' => '2027-03-10', 'to_date' => '2027-03-11', 'status' => LeaveStatus::Approved])->id;
        $refused = $this->leave(['from_date' => '2027-04-01', 'to_date' => '2027-04-01', 'status' => LeaveStatus::Rejected])->id;

        $this->postJson(self::URL."/{$pending}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->postJson(self::URL."/{$future}/cancel")->assertOk();

        foreach ([$pending, $begun, $refused] as $id) {
            $this->postJson(self::URL."/{$id}/cancel")->assertConflict()->assertJsonPath('code', 'leave_already_decided');
        }

        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::LeaveCancel)->count());
    }

    public function test_only_the_owner_cancels(): void
    {
        $id = $this->leave()->id;
        $this->signIn($this->manager);

        $this->postJson(self::URL."/{$id}/cancel")->assertNotFound();
    }

    public function test_a_representative_cancels_from_the_app(): void
    {
        $rep = User::factory()->rep()->withRole(SystemRole::Rep)->create();
        $id = $this->leave(['user_id' => $rep->id])->id;
        $this->signIn($rep);

        $this->postJson(self::URL."/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
    }

    public function test_the_list_has_mine_those_to_decide_and_all_of_them(): void
    {
        $mine = $this->leave(['from_date' => '2027-03-20', 'to_date' => '2027-03-21', 'created_at' => '2027-03-02 09:00:00'])->id;
        $approved = $this->leave(['from_date' => '2027-04-05', 'to_date' => '2027-04-06', 'status' => LeaveStatus::Approved, 'created_at' => '2027-03-01 09:00:00'])->id;
        $managers = $this->leave(['user_id' => $this->manager->id, 'approver_id' => $this->executive->id, 'created_at' => '2027-03-03 09:00:00'])->id;

        $this->assertSame([$mine, $approved], $this->ids());

        $this->signIn($this->manager);
        $this->assertSame([$managers], $this->ids());
        $this->assertSame([$mine], $this->ids('?scope=to_decide'));

        $this->signIn($this->person(SystemRole::Accounting));
        $this->assertSame([$managers, $mine, $approved], $this->ids('?scope=all'));
        $this->assertSame([$approved], $this->ids('?scope=all&status=APPROVED'));
        $this->assertSame([$managers], $this->ids("?scope=all&user_id={$this->manager->id}"));
        $this->assertSame([$approved], $this->ids('?scope=all&from=2027-04-06'));
        $this->assertSame([$managers, $mine], $this->ids('?scope=all&to=2027-03-20'));
        $this->assertSame([$managers], $this->ids('?scope=all&q=مازن'));
    }

    public function test_the_list_asks_the_same_queries_however_long_it_is(): void
    {
        $count = function (): int {
            $this->signIn(User::query()->findOrFail($this->manager->id));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL.'?scope=to_decide')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->leave();
        // The first request also fills the cache of permissions.
        $count();
        $one = $count();
        $this->leave(['from_date' => '2027-04-01', 'to_date' => '2027-04-02']);
        $this->leave(['from_date' => '2027-05-01', 'to_date' => '2027-05-02']);

        $this->assertSame($one, $count());
    }

    public function test_the_deactivation_preview_shows_what_waits(): void
    {
        $id = $this->leave()->id;
        $it = $this->person(SystemRole::It);
        $this->signIn($it);

        $this->getJson("/api/v1/users/{$this->employee->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.pending_documents', [['type' => 'leave', 'id' => $id, 'status' => 'PENDING']])
            ->assertJsonPath('data.outcome.0.goes_to', 'تبقى بانتظار القرار');
        $this->getJson("/api/v1/users/{$this->manager->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.outcome', [['what' => 'إجازات بانتظار قراره: 1', 'goes_to' => 'يقررها المدير التنفيذي']]);
    }

    public function test_approving_past_days_clears_the_attendance_flags_of_those_days(): void
    {
        $leave = $this->leave(['from_date' => '2027-03-07', 'to_date' => '2027-03-08', 'reason' => 'مرض']);
        $first = $this->missed($this->employee, '2027-03-07');
        $second = $this->missed($this->employee, '2027-03-08');
        $after = $this->missed($this->employee, '2027-03-09');
        $another = $this->missed($this->manager, '2027-03-07');
        $short = Flag::factory()->create(['type' => FlagType::Attendance, 'subject_user_id' => $this->employee->id, 'ref_type' => FlagRefType::AttendanceSession, 'details' => ['work_date' => '2027-03-08']]);
        $this->signIn($this->manager);

        $this->getJson(self::URL.'?scope=to_decide')->assertOk()->assertJsonPath('data.0.absence_flags_to_close', 2);
        $this->postJson(self::URL."/{$leave->id}/decision", ['decision' => 'APPROVED'])->assertOk()->assertJsonPath('data.absence_flags_to_close', null);

        $this->assertSame(
            [FlagStatus::AutoCleared, FlagStatus::AutoCleared, FlagStatus::AutoCleared, FlagStatus::Open, FlagStatus::Open],
            [$first->refresh()->status, $second->refresh()->status, $short->refresh()->status, $after->refresh()->status, $another->refresh()->status],
        );
    }

    public function test_a_refused_leave_clears_no_flag(): void
    {
        $leave = $this->leave(['from_date' => '2027-03-07', 'to_date' => '2027-03-08', 'reason' => 'مرض']);
        $flag = $this->missed($this->employee, '2027-03-07');
        $this->signIn($this->manager);

        $this->postJson(self::URL."/{$leave->id}/decision", ['decision' => 'REJECTED', 'reason' => 'ضغط عمل'])->assertOk();

        $this->assertSame(FlagStatus::Open, $flag->refresh()->status);
    }

    private function missed(User $user, string $date): Flag
    {
        return Flag::factory()->create([
            'type' => FlagType::Attendance,
            'subject_user_id' => $user->id,
            'ref_type' => FlagRefType::User,
            'ref_id' => $user->id,
            'occurrence' => $date,
            'details' => ['work_date' => $date, 'kind' => 'ABSENT'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function person(SystemRole $role, array $attributes = []): User
    {
        return User::factory()->withRole($role)->create($attributes);
    }

    /**
     * A leave of the employee that waits for their manager.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function leave(array $attributes = []): Leave
    {
        return Leave::factory()->create(['user_id' => $this->employee->id, 'approver_id' => $this->manager->id, ...$attributes]);
    }

    private function signIn(User $user): void
    {
        // Or the guard of the earlier user would still answer.
        Auth::forgetGuards();
        $this->actingAs($user, $user->type->value === 'REP' ? 'rep' : 'clerk');
    }

    /**
     * @return TestResponse<Response>
     */
    private function ask(string $from, string $to, ?string $reason = null): TestResponse
    {
        return $this->postJson(self::URL, ['from' => $from, 'to' => $to, ...$reason === null ? [] : ['reason' => $reason]]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function decide(int $id, string $decision, ?string $reason = null): TestResponse
    {
        return $this->postJson(self::URL."/{$id}/decision", ['decision' => $decision, ...$reason === null ? [] : ['reason' => $reason]]);
    }

    /**
     * @return list<int>
     */
    private function ids(string $query = ''): array
    {
        return array_column($this->getJson(self::URL.$query)->assertOk()->json('data'), 'id');
    }

    private function assertTold(User $user, NotificationType $type): void
    {
        Notification::assertSentTo($user, UserNotification::class, fn (UserNotification $notification): bool => $notification->type === $type);
    }
}
