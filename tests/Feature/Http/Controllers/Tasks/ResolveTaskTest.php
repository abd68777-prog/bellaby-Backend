<?php

namespace Tests\Feature\Http\Controllers\Tasks;

use App\Enums\AuditAction;
use App\Enums\DeductionSource;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\TaskStatus;
use App\Models\AuditLog;
use App\Models\Deduction;
use App\Models\Task;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class ResolveTaskTest extends TaskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn($this->executive);
    }

    public function test_only_who_decides_on_overdue_tasks_gets_in(): void
    {
        $task = $this->overdueTask();

        $this->signIn($this->supervisor);
        $this->resolve($task, 'CLOSE')->assertForbidden();
        $this->signIn($this->person(SystemRole::Monitoring, 'نور'));
        $this->resolve($task, 'CLOSE')->assertForbidden();
    }

    public function test_a_deduction_leaves_the_task_open_overdue_and_out_of_the_inbox(): void
    {
        $task = $this->overdueTask();
        $this->assertInbox([$task->id]);

        $response = $this->resolve($task, 'DEDUCT', '25.00')->assertOk()
            ->assertJsonPath('data.status', 'NEW')
            ->assertJsonPath('data.is_overdue', true);

        $deduction = Deduction::query()->sole();
        $response->assertJsonPath('data.resolution', [
            'reason' => 'تأخير بلا عذر',
            'by' => ['id' => $this->executive->id, 'name' => 'رنا'],
            'at' => '2027-03-10T09:00:00Z',
            'deduction_id' => $deduction->id,
            'on_behalf_of' => null,
            'action' => 'DEDUCT',
            'deduction' => ['id' => $deduction->id, 'amount' => '25.00'],
        ]);
        $this->assertSame(
            [$this->rep->id, '2027-03', '25.00', DeductionSource::Task, 'تأخير بلا عذر', $task->id, $this->executive->id],
            [$deduction->user_id, $deduction->month, $deduction->amount, $deduction->source, $deduction->reason, $deduction->task_id, $deduction->created_by],
        );
        Notification::assertSentTo($this->rep, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::DeductionRecorded);
        $this->assertInbox([]);

        // It may be decided on again.
        $this->resolve($task, 'CLOSE')->assertOk()->assertJsonPath('data.resolution.action', 'CLOSE')->assertJsonPath('data.resolution.deduction', null);
        $this->assertDatabaseCount('task_resolutions', 2);
    }

    public function test_the_deduction_is_of_the_month_of_the_decision_in_damascus(): void
    {
        $task = $this->overdueTask();
        // Past midnight there, and so already April.
        $this->travelTo('2027-03-31 21:30:00');

        $this->resolve($task, 'DEDUCT', '25.00')->assertOk();

        $this->assertSame('2027-04', Deduction::query()->sole()->month);
    }

    public function test_a_task_is_closed_with_or_without_a_deduction(): void
    {
        $this->resolve($this->overdueTask(), 'DEDUCT_AND_CLOSE', '10.00')->assertOk()->assertJsonPath('data.status', 'RESOLVED')->assertJsonPath('data.is_overdue', false);
        $this->assertDatabaseCount('deductions', 1);

        $task = $this->overdueTask(['status' => TaskStatus::InProgress]);
        $this->resolve($task, 'CLOSE')->assertOk()->assertJsonPath('data.status', 'RESOLVED')->assertJsonPath('data.resolution.deduction_id', null);
        $this->assertDatabaseCount('deductions', 1);
        $this->resolve($task, 'CLOSE')->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'RESOLVED')
            ->assertJsonPath('changed_by.id', $this->executive->id);
    }

    public function test_a_task_that_is_not_overdue_is_not_decided_on(): void
    {
        foreach ([$this->task(), $this->submittedTask(['due_at' => '2027-03-09 09:00:00']), $this->task(['due_at' => now()])] as $task) {
            $this->resolve($task, 'DEDUCT', '25.00')->assertConflict()->assertJsonPath('code', 'invalid_status');
        }

        $this->assertDatabaseEmpty('deductions');
    }

    public function test_the_same_request_sent_twice_deducts_once_and_a_second_decision_deducts_again(): void
    {
        $task = $this->overdueTask();
        $key = (string) Str::uuid();

        $this->resolve($task, 'DEDUCT', '25.00', $key)->assertOk();
        $this->resolve($task, 'DEDUCT', '25.00', $key)->assertOk();
        $this->assertDatabaseCount('deductions', 1);

        $this->resolve($task, 'DEDUCT', '25.00', (string) Str::uuid())->assertOk();
        $this->assertDatabaseCount('deductions', 2);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_receives_a_422(array $input, string $field): void
    {
        $this->postJson(self::URL."/{$this->overdueTask()->id}/resolve", ['reason' => 'x', ...$input])->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('task_resolutions');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'no action' => [[], 'action'],
            'no such action' => [['action' => 'IGNORE'], 'action'],
            'an action that is no word' => [['action' => ['DEDUCT']], 'action'],
            'no reason' => [['action' => 'CLOSE', 'reason' => ''], 'reason'],
            'no amount to deduct' => [['action' => 'DEDUCT'], 'deduction_amount'],
            'no amount to deduct and close' => [['action' => 'DEDUCT_AND_CLOSE'], 'deduction_amount'],
            'nothing deducted' => [['action' => 'DEDUCT', 'deduction_amount' => '0.00'], 'deduction_amount'],
            'an amount without a deduction' => [['action' => 'CLOSE', 'deduction_amount' => '5.00'], 'deduction_amount'],
        ];
    }

    public function test_a_delegate_closes_without_deducting_and_not_their_own(): void
    {
        $delegate = $this->person(SystemRole::SalesManager, 'لينا', $this->executive);
        $this->delegateTo($delegate);
        $own = $this->overdueTask(['assigned_by' => $this->executive->id, 'assignee_id' => $delegate->id]);
        $task = $this->overdueTask();
        $timely = $this->task();
        $this->signIn($delegate);

        $this->assertInbox([$task->id]);
        $this->getJson(self::URL."/{$task->id}")->assertOk();
        $this->getJson(self::URL."/{$timely->id}")->assertNotFound();
        $this->getJson(self::URL.'?scope=all')->assertForbidden();
        $this->resolve($task, 'DEDUCT', '25.00')->assertForbidden();
        $this->resolve($own, 'CLOSE')->assertForbidden()->assertJsonPath('code', 'self_decision_forbidden');
        $this->resolve($task, 'CLOSE')->assertOk()
            ->assertJsonPath('data.resolution.by.id', $delegate->id)
            ->assertJsonPath('data.resolution.on_behalf_of.id', $this->executive->id);

        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::TaskResolve, 'entity_id' => $task->id, 'user_id' => $delegate->id, 'on_behalf_of_id' => $this->executive->id]);
        $this->assertDatabaseEmpty('deductions');
    }

    public function test_the_amount_is_for_who_was_deducted_from_and_who_may_see_deductions(): void
    {
        $task = $this->overdueTask();
        $this->resolve($task, 'DEDUCT', '25.00')->assertOk();
        $url = self::URL."/{$task->id}";

        $this->signIn($this->rep);
        $this->getJson($url)->assertOk()->assertJsonPath('data.resolution.deduction.amount', '25.00');

        foreach ([$this->supervisor, $this->person(SystemRole::Monitoring, 'نور')] as $viewer) {
            $this->signIn($viewer);
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.resolution.action', 'DEDUCT')
                ->assertJsonPath('data.resolution.reason', 'تأخير بلا عذر')
                ->assertJsonPath('data.resolution.deduction_id', null)
                ->assertJsonPath('data.resolution.deduction', null);
        }

        $log = AuditLog::query()->where('action', AuditAction::TaskResolve)->sole();
        $this->assertEqualsCanonicalizing(['status', 'action', 'reason'], array_keys((array) $log->after));
    }

    public function test_a_later_rejection_returns_the_task_to_the_inbox(): void
    {
        $task = $this->overdueTask();
        $this->resolve($task, 'DEDUCT', '25.00')->assertOk();

        $this->signIn($this->rep);
        $submission = $this->postJson(self::URL."/{$task->id}/submissions", ['note' => 'تم'])->assertOk()->json('data.submissions.0.id');
        $this->signIn($this->supervisor);
        $this->postJson(self::URL."/{$task->id}/submissions/{$submission}/decision", ['decision' => 'REJECTED', 'reason' => 'ناقصة'])->assertOk();

        $this->signIn($this->executive);
        $this->assertInbox([$task->id]);
    }

    public function test_the_next_assignee_does_not_see_what_was_decided_on_the_last(): void
    {
        $task = $this->overdueTask();
        $this->resolve($task, 'DEDUCT', '25.00')->assertOk();

        $this->signIn($this->supervisor);
        $this->postJson(self::URL."/{$task->id}/reassign", ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر', 'due_at' => '2027-03-11T09:00:00Z'])
            ->assertOk()->assertJsonPath('data.resolution', null);

        $this->signIn($this->executive);
        $this->assertInbox([]);
        $this->travelTo('2027-03-11 09:00:01');
        $this->assertInbox([$task->id]);
    }

    public function test_the_inbox_describes_an_overdue_task(): void
    {
        $task = $this->overdueTask(['title' => 'زيارة المشفى']);

        $this->getJson('/api/v1/me/pending-decisions?kind=OVERDUE_TASK')->assertOk()->assertJsonPath('data.0', [
            'kind' => 'OVERDUE_TASK',
            'ref_id' => $task->id,
            'waiting_since' => '2027-03-09T20:59:00.000000Z',
            'delegable' => true,
            'screen' => 'G07',
            'title' => 'مهمة متأخرة: زيارة المشفى',
            'requested_by' => null,
            'meta' => ['assignee' => 'سامر', 'assigned_by' => 'مازن'],
            'due_at' => null,
        ]);
    }

    public function test_a_deduction_names_an_overdue_task_of_the_employee(): void
    {
        $input = ['user_id' => $this->rep->id, 'month' => '2027-03', 'amount' => '5.00', 'source' => 'TASK', 'reason' => 'تأخير'];
        $late = $this->overdueTask();

        $this->postJson('/api/v1/deductions', [...$input, 'task_id' => $late->id])->assertCreated()->assertJsonPath('data.task_id', $late->id);
        // For the task it is a decision like any other.
        $this->assertInbox([]);
        $this->getJson(self::URL."/{$late->id}")->assertOk()
            ->assertJsonPath('data.status', 'NEW')
            ->assertJsonPath('data.is_overdue', true)
            ->assertJsonPath('data.resolution.action', 'DEDUCT')
            ->assertJsonPath('data.resolution.reason', 'تأخير')
            ->assertJsonPath('data.resolution.deduction.amount', '5.00');

        foreach ([$this->task()->id, $this->overdueTask(['assignee_id' => $this->otherRep->id])->id] as $id) {
            $this->postJson('/api/v1/deductions', [...$input, 'task_id' => $id])->assertUnprocessable()->assertJsonValidationErrors('task_id');
        }

        $this->postJson('/api/v1/deductions', [...$input, 'source' => 'OTHER', 'task_id' => $late->id])->assertUnprocessable()->assertJsonValidationErrors('task_id');
    }

    /**
     * @param  list<int>  $ids
     */
    private function assertInbox(array $ids): void
    {
        $this->assertSame($ids, $this->getJson('/api/v1/me/pending-decisions?kind=OVERDUE_TASK')->assertOk()->json('data.*.ref_id'));
    }

    /**
     * @return TestResponse<Response>
     */
    private function resolve(Task $task, string $action, ?string $amount = null, ?string $key = null): TestResponse
    {
        return $this->postJson(
            self::URL."/{$task->id}/resolve",
            ['action' => $action, 'reason' => 'تأخير بلا عذر', ...$amount === null ? [] : ['deduction_amount' => $amount]],
            $key === null ? [] : ['Idempotency-Key' => $key],
        );
    }
}
