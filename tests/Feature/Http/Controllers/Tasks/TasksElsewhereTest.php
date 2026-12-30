<?php

namespace Tests\Feature\Http\Controllers\Tasks;

use App\Alerts\TaskOverdueAlert;
use App\Enums\AuditAction;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\TaskStatus;
use App\Enums\TaskSubmissionDecision;
use App\Jobs\SendScheduledAlert;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Support\Facades\Notification;

/**
 * What the rest of the system does with tasks.
 */
class TasksElsewhereTest extends TaskTestCase
{
    public function test_an_overdue_task_is_told_once_for_each_date(): void
    {
        $delegate = $this->person(SystemRole::SalesManager, 'لينا');
        $this->delegateTo($delegate);
        $monitoring = $this->person(SystemRole::Monitoring, 'نور');
        $late = $this->overdueTask();
        $this->task();
        $this->submittedTask(['due_at' => '2027-03-09 09:00:00']);

        $this->sendAlert();
        $this->sendAlert();

        foreach ([$this->rep, $this->supervisor, $this->executive, $delegate] as $user) {
            $told = Notification::sent($user, UserNotification::class);
            $this->assertSame([[NotificationType::TaskOverdue, $late->id]], $told->map(fn (UserNotification $sent): array => [$sent->type, $sent->refId])->all());
        }

        Notification::assertNothingSentTo($monitoring);
        $this->assertSame('R25', NotificationType::TaskOverdue->screenFor($this->rep));

        $late->update(['due_at' => '2027-03-10 08:00:00']);
        $this->sendAlert();
        Notification::assertSentToTimes($this->rep, UserNotification::class, 2);
        $this->assertContains(TaskOverdueAlert::class, config()->array('alerts.daily'));
    }

    public function test_the_open_tasks_a_closed_account_gave_pass_to_its_manager(): void
    {
        $open = $this->task();
        $done = $this->task(['status' => TaskStatus::Approved]);
        $assigned = $this->task(['assigned_by' => $this->executive->id, 'assignee_id' => $this->supervisor->id]);
        $this->signIn($this->person(SystemRole::It, 'وائل'));
        $preview = $this->getJson("/api/v1/users/{$this->supervisor->id}/deactivation-preview")->assertOk()
            ->assertJsonPath('data.open_tasks_assigned_to', 1)
            ->assertJsonPath('data.open_tasks_assigned_by', 1)
            ->json('data.outcome.*.what');
        $this->assertSame(['مهام مفتوحة مسندة إليه: 1', 'مهام مفتوحة أسندها: 1'], $preview);

        $this->deactivate($this->supervisor);

        $this->assertSame($this->executive->id, $open->refresh()->assigned_by);
        $this->assertSame($this->supervisor->id, $done->refresh()->assigned_by);
        $this->assertSame([$this->supervisor->id, TaskStatus::New], [$assigned->refresh()->assignee_id, $assigned->status]);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::TaskReassign, 'entity_id' => $open->id]);
    }

    public function test_the_executive_takes_them_when_the_manager_cannot(): void
    {
        $manager = $this->person(SystemRole::ScientificManager, 'لينا', $this->executive);
        $this->supervisor->update(['manager_id' => $manager->id]);
        $toManager = $this->submittedTask();
        $ofManager = $this->task(['assignee_id' => $manager->id]);
        $this->signIn($this->person(SystemRole::It, 'وائل'));

        $this->deactivate($this->supervisor);
        $this->assertSame($manager->id, $toManager->refresh()->assigned_by);
        // Nobody reviews their own work.
        $this->assertSame($this->executive->id, $ofManager->refresh()->assigned_by);

        $manager->forceFill(['deactivated_at' => now()])->save();
        $second = $this->person(SystemRole::Supervisor, 'باسل', $manager);
        $orphan = $this->person(SystemRole::Supervisor, 'رامي');
        $tasks = [$this->task(['assigned_by' => $second->id]), $this->task(['assigned_by' => $orphan->id])];
        $this->deactivate($second);
        $this->deactivate($orphan);

        foreach ($tasks as $task) {
            $this->assertSame($this->executive->id, $task->refresh()->assigned_by);
        }
    }

    public function test_the_phone_pulls_open_tasks_whole_and_drops_the_others(): void
    {
        $this->withHeaders(['X-App-Version' => '9.0.0']);
        $open = $this->task(['description' => 'مع الصور']);
        $review = $this->submittedTask(['due_at' => '2027-03-20 09:00:00']);
        $closed = $this->task(['status' => TaskStatus::Approved]);
        $taken = $this->task();
        $longClosed = $this->task(['status' => TaskStatus::Approved, 'updated_at' => '2027-03-01 09:00:00']);
        $this->postJson(self::URL."/{$taken->id}/reassign", ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'])->assertOk();
        $this->signIn($this->rep);

        $first = $this->getJson('/api/v1/mobile/sync/pull')->assertOk()
            ->assertJsonPath('data.tasks.*.id', [$open->id, $review->id])
            ->assertJsonPath('data.tasks.0.description', 'مع الصور')
            ->assertJsonPath('deleted.tasks', []);
        $this->assertCount(1, $first->json('data.tasks.1.submissions'));

        $this->getJson('/api/v1/mobile/sync/pull?since=2027-03-09T09:00:00Z')->assertOk()
            ->assertJsonPath('data.tasks.*.id', [$open->id, $review->id])
            ->assertJsonPath('deleted.tasks', [$closed->id, $taken->id]);
        $this->assertNotContains($longClosed->id, [$closed->id, $taken->id]);
    }

    public function test_the_profile_and_the_warehouse_board_count_the_open_ones(): void
    {
        $worker = $this->person(SystemRole::WarehouseWorker, 'سامي');
        $this->task(['assignee_id' => $worker->id]);
        $this->submittedTask(['assignee_id' => $worker->id]);
        $this->task(['assignee_id' => $worker->id, 'status' => TaskStatus::Resolved]);
        $this->signIn($worker);

        $this->getJson('/api/v1/me/profile')->assertOk()->assertJsonPath('data.open_tasks', 2);
        $this->getJson('/api/v1/dashboard/summary')->assertOk()->assertJsonPath('data.my_open_tasks_count', 2);
    }

    public function test_the_executives_board_shows_what_each_completed_of_what_was_due(): void
    {
        // March begins in Damascus at 21:00 of the 28th.
        $first = $this->approved('2027-02-28 21:00:00', '2027-02-28 21:00:00');
        $this->approved('2027-03-08 09:00:00', '2027-03-08 09:00:01');
        $this->task(['due_at' => '2027-03-31 20:59:59']);
        $this->overdueTask(['status' => TaskStatus::Resolved]);
        TaskSubmission::factory()->for($first)->create(['decision' => TaskSubmissionDecision::Rejected]);
        // Neither is due in March.
        $this->approved('2027-02-28 20:59:59', '2027-02-28 09:00:00');
        $this->task(['due_at' => '2027-03-31 21:00:00']);
        $this->submittedTask(['assignee_id' => $this->otherRep->id]);
        $this->signIn($this->executive);

        $this->getJson('/api/v1/dashboard/executive?month=2027-03')->assertOk()
            ->assertJsonPath('data.task_completion', [
                ['user' => ['id' => $this->rep->id, 'name' => 'سامر'], 'approved' => 2, 'due' => 4, 'completion_pct' => 50, 'on_time_pct' => 25],
                ['user' => ['id' => $this->otherRep->id, 'name' => 'هدى'], 'approved' => 0, 'due' => 1, 'completion_pct' => 0, 'on_time_pct' => 0],
            ]);
    }

    public function test_the_executives_board_names_the_lowest_of_each_comparison_group(): void
    {
        [$logistics, $worker, $it] = [$this->person(SystemRole::Logistics, 'آدم'), $this->person(SystemRole::WarehouseWorker, 'باسم'), $this->person(SystemRole::It, 'جاد')];
        $this->approved('2027-03-08 09:00:00', '2027-03-08 09:00:00');
        $this->task(['assignee_id' => $this->otherRep->id]);
        $this->task(['assignee_id' => $logistics->id]);
        $this->task(['assignee_id' => $worker->id]);
        $this->task(['assignee_id' => $it->id, 'status' => TaskStatus::Approved]);
        // Not rated, so compared with nobody.
        $this->task(['assignee_id' => $this->executive->id]);
        $this->signIn($this->executive);

        $lowest = $this->getJson('/api/v1/dashboard/executive?month=2027-03')->assertOk()->json('data.lowest_by_tasks');

        $this->assertEquals([
            ['المندوبون', $this->otherRep->id, 0],
            ['الإداريون', $logistics->id, 0],
            ['الإداريون', $worker->id, 0],
        ], array_map(fn (array $row): array => [$row['group']['name'], $row['user']['id'], $row['completion_pct']], $lowest));
        $this->getJson('/api/v1/dashboard/executive?month=2027-02')->assertOk()->assertJsonPath('data.lowest_by_tasks', []);
    }

    private function approved(string $dueAt, string $sentAt): Task
    {
        $task = $this->task(['status' => TaskStatus::Approved, 'due_at' => $dueAt]);
        TaskSubmission::factory()->for($task)->create(['submitted_at' => $sentAt, 'decision' => TaskSubmissionDecision::Accepted]);

        return $task;
    }

    private function deactivate(User $user): void
    {
        $this->postJson("/api/v1/users/{$user->id}/deactivate", ['reason' => 'استقالة'])->assertOk();
    }

    private function sendAlert(): void
    {
        app()->call([new SendScheduledAlert(TaskOverdueAlert::class), 'handle']);
    }
}
