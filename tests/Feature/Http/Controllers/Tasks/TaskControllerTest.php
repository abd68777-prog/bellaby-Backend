<?php

namespace Tests\Feature\Http\Controllers\Tasks;

use App\Enums\AuditAction;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\TaskStatus;
use App\Enums\TaskSubmissionDecision;
use App\Enums\UploadPurpose;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;

class TaskControllerTest extends TaskTestCase
{
    public function test_a_guest_receives_a_401(): void
    {
        Auth::forgetGuards();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/1')->assertUnauthorized();

        foreach (['', '/1/start', '/1/submissions', '/1/submissions/1/decision', '/1/reassign', '/1/resolve'] as $path) {
            $this->postJson(self::URL.$path)->assertUnauthorized();
        }
    }

    public function test_an_agent_receives_a_403_and_a_representative_gives_no_tasks(): void
    {
        $agent = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()]);
        $this->signIn($agent);
        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, $this->input())->assertForbidden();

        // The web alone gives and reviews.
        $this->signIn($this->rep);
        $this->postJson(self::URL, $this->input())->assertUnauthorized();
    }

    public function test_a_task_outside_the_viewers_sight_receives_a_404(): void
    {
        $task = $this->submittedTask();
        $submission = $task->submissions->sole();

        foreach ([$this->otherRep, $this->person(SystemRole::Accounting, 'لينا')] as $stranger) {
            $this->signIn($stranger);
            $this->getJson(self::URL."/{$task->id}")->assertNotFound();
            $this->postJson(self::URL."/{$task->id}/start")->assertNotFound();
            $this->postJson(self::URL."/{$task->id}/submissions", ['note' => 'تم'])->assertNotFound();
        }

        $this->postJson(self::URL."/{$task->id}/submissions/{$submission->id}/decision", ['decision' => 'ACCEPTED'])->assertNotFound();
        $this->postJson(self::URL."/{$task->id}/reassign", ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'])->assertNotFound();
        $this->signIn($this->executive);
        $this->postJson(self::URL.'/999999/resolve', ['action' => 'CLOSE', 'reason' => 'سفر'])->assertNotFound();
    }

    public function test_who_gave_it_who_does_it_the_executive_and_monitoring_see_a_task(): void
    {
        $task = $this->task();

        foreach ([$this->supervisor, $this->rep, $this->executive, $this->person(SystemRole::Monitoring, 'نور')] as $viewer) {
            $this->signIn($viewer);
            $this->getJson(self::URL."/{$task->id}")->assertOk()->assertJsonPath('data.id', $task->id);
        }
    }

    public function test_a_task_is_given_with_its_files_told_and_logged(): void
    {
        $file = $this->fileOf($this->supervisor);

        $this->postJson(self::URL, $this->input(['description' => 'مع الصور', 'priority' => 'HIGH', 'due_at' => '2027-03-12T23:59:00+03:00', 'attachments' => [$file->id]]))
            ->assertCreated()
            ->assertJsonPath('data.title', 'زيارة المشفى')
            ->assertJsonPath('data.description', 'مع الصور')
            ->assertJsonPath('data.priority', 'HIGH')
            ->assertJsonPath('data.source', 'MANUAL')
            ->assertJsonPath('data.status', 'NEW')
            ->assertJsonPath('data.is_overdue', false)
            ->assertJsonPath('data.assigned_by', ['id' => $this->supervisor->id, 'name' => 'مازن'])
            ->assertJsonPath('data.assignee', ['id' => $this->rep->id, 'name' => 'سامر'])
            ->assertJsonPath('data.due_at', '2027-03-12T20:59:00Z')
            ->assertJsonPath('data.attachments.0.upload_id', $file->id)
            ->assertJsonPath('data.submissions', [])
            ->assertJsonPath('data.on_time', null)
            ->assertJsonPath('data.resolution', null)
            ->assertJsonPath('data.started_at', null);

        $task = Task::query()->sole();
        $this->assertTold($this->rep, NotificationType::TaskAssigned, $task);
        $this->assertSame(AuditAction::TaskCreate, AuditLog::query()->sole()->action);
    }

    public function test_a_task_without_a_priority_is_normal(): void
    {
        $this->postJson(self::URL, $this->input())->assertCreated()->assertJsonPath('data.priority', 'NORMAL')->assertJsonPath('data.description', null);
    }

    public function test_tasks_go_to_the_direct_team_only(): void
    {
        $gone = User::factory()->rep()->deactivated()->create(['manager_id' => $this->supervisor->id]);

        foreach ([$this->supervisor, $this->executive, $gone] as $user) {
            $this->postJson(self::URL, $this->input(['assignee_id' => $user->id]))->assertUnprocessable()
                ->assertJsonPath('code', 'assignee_not_allowed')
                ->assertJsonValidationErrors('assignee_id');
        }

        $this->signIn($this->executive);
        $this->postJson(self::URL, $this->input())->assertCreated();
        $agent = User::factory()->withRole(SystemRole::Agent)->create(['agent_id' => Agent::factory()]);
        $this->postJson(self::URL, $this->input(['assignee_id' => $agent->id]))->assertUnprocessable()->assertJsonPath('code', 'assignee_not_allowed');
        $this->assertDatabaseCount('tasks', 1);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_receives_a_422(array $change, string $field): void
    {
        $this->postJson(self::URL, $this->input($change))->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('tasks');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'no title' => [['title' => ''], 'title'],
            'a long title' => [['title' => str_repeat('a', 201)], 'title'],
            'a long description' => [['description' => str_repeat('a', 5001)], 'description'],
            'no such priority' => [['priority' => 'URGENT'], 'priority'],
            'nobody' => [['assignee_id' => null], 'assignee_id'],
            'no date' => [['due_at' => null], 'due_at'],
            'no real date' => [['due_at' => 'soonish'], 'due_at'],
            'a time gone by' => [['due_at' => '2027-03-10T08:59:59Z'], 'due_at'],
            'a department request, which has no table yet' => [['department_request_id' => 1], 'department_request_id'],
            'eleven files' => [['attachments' => array_fill(0, 11, 'x')], 'attachments'],
        ];
    }

    public function test_a_file_is_the_users_own_meant_for_a_task_and_used_once(): void
    {
        $used = $this->fileOf($this->supervisor);
        $this->task()->attachments()->attach($used);

        foreach ([$this->fileOf($this->rep), $this->fileOf($this->supervisor, UploadPurpose::DamagePhoto), $used] as $file) {
            $this->postJson(self::URL, $this->input(['attachments' => [$file->id]]))->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        }
    }

    public function test_the_assignee_starts_it_once(): void
    {
        $task = $this->task();
        $this->postJson(self::URL."/{$task->id}/start")->assertForbidden();

        $this->signIn($this->rep);
        $this->postJson(self::URL."/{$task->id}/start")->assertOk()
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.started_at', '2027-03-10T09:00:00Z');
        $this->postJson(self::URL."/{$task->id}/start")->assertConflict()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('current_status', 'IN_PROGRESS')
            ->assertJsonPath('changed_by.id', $this->rep->id);

        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::TaskStart, 'entity_id' => $task->id, 'user_id' => $this->rep->id]);
    }

    public function test_a_task_is_handed_in_from_new_with_a_note_or_a_file(): void
    {
        $byNote = $this->task();
        $byFile = $this->task(['status' => TaskStatus::InProgress]);
        $this->postJson(self::URL."/{$byNote->id}/submissions", ['note' => 'تم'])->assertForbidden();

        $this->signIn($this->rep);
        $file = $this->fileOf($this->rep);
        $this->postJson(self::URL."/{$byNote->id}/submissions", ['note' => 'تم'])->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.submissions.0.note', 'تم')
            ->assertJsonPath('data.submissions.0.submitted_at', '2027-03-10T09:00:00Z')
            ->assertJsonPath('data.submissions.0.decision', null)
            ->assertJsonPath('data.on_time', null);
        $this->postJson(self::URL."/{$byFile->id}/submissions", ['attachments' => [$file->id]])->assertOk()
            ->assertJsonPath('data.submissions.0.note', null)
            ->assertJsonPath('data.submissions.0.attachments.0.upload_id', $file->id);

        $this->assertTold($this->supervisor, NotificationType::TaskSubmitted, $byNote);
        $this->postJson(self::URL."/{$byNote->id}/submissions", ['note' => 'تم'])->assertConflict()->assertJsonPath('current_status', 'SUBMITTED');
        $this->assertDatabaseCount('task_submissions', 2);
    }

    public function test_an_empty_submission_receives_a_422(): void
    {
        $task = $this->task();
        $this->signIn($this->rep);

        foreach ([[], ['note' => '  ', 'attachments' => []]] as $empty) {
            $this->postJson(self::URL."/{$task->id}/submissions", $empty)->assertUnprocessable()->assertJsonPath('code', 'submission_empty');
        }

        $this->postJson(self::URL."/{$task->id}/submissions", ['note' => str_repeat('a', 5001)])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
    }

    public function test_an_accepted_submission_closes_the_task(): void
    {
        $task = $this->submittedTask();
        $submission = $task->submissions->sole();
        $url = self::URL."/{$task->id}/submissions/{$submission->id}/decision";

        $this->postJson($url, ['decision' => 'ACCEPTED', 'reason' => 'ممتاز'])->assertOk()
            ->assertJsonPath('data.status', 'APPROVED')
            ->assertJsonPath('data.on_time', true)
            ->assertJsonPath('data.submissions.0.decision', 'ACCEPTED')
            ->assertJsonPath('data.submissions.0.reject_reason', null)
            ->assertJsonPath('data.submissions.0.decided_by.id', $this->supervisor->id)
            ->assertJsonPath('data.submissions.0.decided_at', '2027-03-10T09:00:00Z');

        $this->assertTold($this->rep, NotificationType::TaskDecided, $task);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::TaskSubmissionDecide, 'entity_type' => 'task_submission', 'entity_id' => $submission->id]);
        $this->postJson($url, ['decision' => 'REJECTED', 'reason' => 'لا'])->assertConflict()
            ->assertJsonPath('current_status', 'APPROVED')
            ->assertJsonPath('changed_by.id', $this->supervisor->id);
    }

    public function test_only_the_assigner_decides_on_a_submission(): void
    {
        $task = $this->submittedTask();
        $url = self::URL."/{$task->id}/submissions/{$task->submissions->sole()->id}/decision";

        $this->signIn($this->executive);
        $this->postJson($url, ['decision' => 'ACCEPTED'])->assertForbidden();
        $this->signIn($this->rep);
        $this->postJson($url, ['decision' => 'ACCEPTED'])->assertUnauthorized();
    }

    public function test_a_rejection_needs_a_reason(): void
    {
        $task = $this->submittedTask();
        $url = self::URL."/{$task->id}/submissions/{$task->submissions->sole()->id}/decision";

        $this->postJson($url, ['decision' => 'REJECTED'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($url, ['decision' => 'MAYBE'])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame(TaskStatus::Submitted, $task->refresh()->status);
    }

    public function test_a_submission_of_another_task_or_an_old_one_is_not_decided_on(): void
    {
        $task = $this->submittedTask();
        $other = $this->submittedTask();
        $old = TaskSubmission::factory()->for($task)->create(['decision' => TaskSubmissionDecision::Rejected, 'decided_by' => $this->supervisor->id, 'decided_at' => now()]);

        $this->postJson(self::URL."/{$task->id}/submissions/{$other->submissions->sole()->id}/decision", ['decision' => 'ACCEPTED'])->assertNotFound();
        $this->postJson(self::URL."/{$task->id}/submissions/{$old->id}/decision", ['decision' => 'ACCEPTED'])->assertConflict();
        $this->assertSame(TaskStatus::Submitted, $task->refresh()->status);
    }

    public function test_a_task_under_review_is_not_overdue_until_it_is_rejected(): void
    {
        $task = $this->submittedTask(['due_at' => '2027-03-10 08:59:00']);
        $url = self::URL."/{$task->id}";
        $this->getJson($url)->assertOk()->assertJsonPath('data.is_overdue', false);

        $this->postJson("{$url}/submissions/{$task->submissions->sole()->id}/decision", ['decision' => 'REJECTED', 'reason' => 'ناقصة'])->assertOk()
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.is_overdue', true)
            ->assertJsonPath('data.submissions.0.reject_reason', 'ناقصة');
        $this->postJson("{$url}/submissions/{$task->submissions->sole()->id}/decision", ['decision' => 'ACCEPTED'])->assertConflict()
            ->assertJsonPath('changed_by.id', $this->supervisor->id);
    }

    #[DataProvider('submissionTimes')]
    public function test_a_task_is_on_time_by_when_the_accepted_submission_was_sent(string $sentAt, bool $onTime): void
    {
        $task = $this->task(['status' => TaskStatus::Approved, 'due_at' => '2027-03-09 20:59:00']);
        TaskSubmission::factory()->for($task)->create(['submitted_at' => '2027-03-08 09:00:00', 'decision' => TaskSubmissionDecision::Rejected]);
        TaskSubmission::factory()->for($task)->create(['submitted_at' => $sentAt, 'decision' => TaskSubmissionDecision::Accepted]);

        $this->getJson(self::URL."/{$task->id}")->assertOk()->assertJsonPath('data.on_time', $onTime)->assertJsonPath('data.is_overdue', false);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function submissionTimes(): array
    {
        return [
            'at the very time' => ['2027-03-09 20:59:00', true],
            'a second later' => ['2027-03-09 20:59:01', false],
        ];
    }

    public function test_a_task_is_given_to_someone_else_as_new(): void
    {
        $task = $this->task(['status' => TaskStatus::InProgress, 'started_at' => now(), 'due_at' => '2027-03-12 20:59:00']);
        $url = self::URL."/{$task->id}";

        $this->postJson("{$url}/reassign", ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'])->assertOk()
            ->assertJsonPath('data.status', 'NEW')
            ->assertJsonPath('data.started_at', null)
            ->assertJsonPath('data.assignee.id', $this->otherRep->id)
            ->assertJsonPath('data.due_at', '2027-03-12T20:59:00Z')
            ->assertJsonPath('data.reassignments', [[
                'from' => ['id' => $this->rep->id, 'name' => 'سامر'],
                'to' => ['id' => $this->otherRep->id, 'name' => 'هدى'],
                'reason' => 'سفر',
                'by' => ['id' => $this->supervisor->id, 'name' => 'مازن'],
                'at' => '2027-03-10T09:00:00Z',
            ]]);

        $this->assertTold($this->otherRep, NotificationType::TaskAssigned, $task);
        $log = AuditLog::query()->where('action', AuditAction::TaskReassign)->sole();
        $this->assertSame([$this->rep->id, $this->otherRep->id, 'سفر'], [$log->before['assignee_id'] ?? null, $log->after['assignee_id'] ?? null, $log->after['reason'] ?? null]);
        $this->signIn($this->rep);
        $this->getJson($url)->assertNotFound();
        $this->signIn($this->otherRep);
        $this->getJson($url)->assertOk();
    }

    public function test_a_refusal_names_the_new_assignee_who_started_and_not_an_earlier_rejection(): void
    {
        $task = $this->submittedTask();
        $url = self::URL."/{$task->id}";
        $this->postJson("{$url}/submissions/{$task->submissions->sole()->id}/decision", ['decision' => 'REJECTED', 'reason' => 'ناقصة'])->assertOk();
        $this->postJson("{$url}/reassign", ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'])->assertOk();
        $this->travelTo('2027-03-10 10:00:00');
        $this->signIn($this->otherRep);
        $this->postJson("{$url}/start")->assertOk();

        $this->postJson("{$url}/start")->assertConflict()
            ->assertJsonPath('changed_by.id', $this->otherRep->id)
            ->assertJsonPath('changed_at', '2027-03-10T10:00:00Z');
    }

    public function test_an_overdue_task_is_not_passed_on_without_another_date(): void
    {
        $task = $this->overdueTask();
        $url = self::URL."/{$task->id}/reassign";
        $input = ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'];

        $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('due_at');
        $this->postJson($url, [...$input, 'due_at' => '2027-03-10T09:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('due_at');
        $this->postJson($url, [...$input, 'due_at' => '2027-03-14T20:59:00Z'])->assertOk()
            ->assertJsonPath('data.due_at', '2027-03-14T20:59:00Z')
            ->assertJsonPath('data.is_overdue', false);

        $this->assertDatabaseHas('task_reassignments', ['task_id' => $task->id, 'previous_due_at' => '2027-03-09 20:59:00']);
    }

    public function test_a_reassignment_is_the_assigners_to_another_of_the_team_before_it_is_handed_in(): void
    {
        $task = $this->task();
        $url = self::URL."/{$task->id}/reassign";

        foreach ([$this->rep, $this->executive] as $user) {
            $this->postJson($url, ['assignee_id' => $user->id, 'reason' => 'سفر'])->assertUnprocessable()->assertJsonPath('code', 'assignee_not_allowed');
        }

        $this->postJson($url, ['assignee_id' => $this->otherRep->id])->assertUnprocessable()->assertJsonValidationErrors('reason');

        foreach ([TaskStatus::Submitted, TaskStatus::Approved, TaskStatus::Resolved] as $status) {
            $task->update(['status' => $status]);
            $this->postJson($url, ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'])->assertConflict()->assertJsonPath('current_status', $status->value);
        }

        $this->signIn($this->executive);
        $this->postJson($url, ['assignee_id' => $this->otherRep->id, 'reason' => 'سفر'])->assertForbidden();
    }

    public function test_a_deactivated_assignee_is_not_told(): void
    {
        $task = $this->submittedTask();
        $this->rep->forceFill(['deactivated_at' => now()])->save();

        $this->postJson(self::URL."/{$task->id}/submissions/{$task->submissions->sole()->id}/decision", ['decision' => 'REJECTED', 'reason' => 'ناقصة'])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_the_list_holds_the_viewers_own_unless_asked_otherwise(): void
    {
        $given = $this->task();
        $own = $this->task(['assigned_by' => $this->executive->id, 'assignee_id' => $this->supervisor->id]);
        $foreign = Task::factory()->create();

        $this->assertListed([$own->id]);
        $this->assertListed([$own->id], 'scope=assigned_to_me');
        $this->assertListed([$given->id], 'scope=assigned_by_me');
        $this->getJson(self::URL.'?scope=all')->assertForbidden();

        foreach ([$this->executive, $this->person(SystemRole::Monitoring, 'نور')] as $viewer) {
            $this->signIn($viewer);
            $this->assertListed([$given->id, $own->id, $foreign->id], 'scope=all');
            $this->assertListed([$given->id], "scope=all&assignee_id={$this->rep->id}");
        }

        $this->signIn($this->rep);
        $this->assertListed([$given->id]);
        $this->getJson(self::URL.'?scope=all')->assertForbidden();
    }

    public function test_the_list_filters_and_sorts(): void
    {
        $this->signIn($this->rep);
        $late = $this->overdueTask(['title' => 'جرد الحقيبة', 'created_at' => '2027-03-01 09:00:00']);
        $lateUnderReview = $this->submittedTask(['due_at' => '2027-03-09 21:00:00', 'created_at' => '2027-03-02 09:00:00']);
        $later = $this->task(['created_at' => '2027-02-01 09:00:00']);

        $this->assertListed([$late->id, $lateUnderReview->id, $later->id]);
        $this->assertListed([$later->id, $lateUnderReview->id, $late->id], 'sort=-due_at');
        $this->assertListed([$later->id, $late->id, $lateUnderReview->id], 'sort=created_at');
        $this->assertListed([$late->id], 'overdue=true');
        $this->assertListed([$lateUnderReview->id, $later->id], 'overdue=false');
        $this->assertListed([$lateUnderReview->id], 'status=SUBMITTED');
        $this->assertListed([], 'source=PLAN');
        $this->assertListed([], 'department_request_id=1');
        $this->assertListed([$late->id], 'q='.urlencode('الحقيبة'));
        // The first is due a minute before midnight in Damascus, the second at midnight.
        $this->assertListed([$late->id], 'to=2027-03-09');
        $this->assertListed([$lateUnderReview->id], 'from=2027-03-10&to=2027-03-10');
        $this->assertListed([$later->id], 'date_field=created_at&to=2027-02-28');
    }

    public function test_an_unknown_filter_value_receives_a_422(): void
    {
        foreach (['scope=team', 'status=LATE', 'overdue=maybe', 'source=X', 'date_field=started_at', 'sort=title', 'assignee_id=x'] as $query) {
            $this->getJson(self::URL."?{$query}")->assertUnprocessable()->assertJsonValidationErrors(explode('=', $query)[0]);
        }
    }

    public function test_the_list_is_loaded_without_a_query_per_task(): void
    {
        $url = self::URL.'?scope=assigned_by_me';
        $this->fullTask();
        $this->getJson($url)->assertOk();

        $count = function () use ($url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $one = $count();
        $this->fullTask();
        $this->fullTask();

        $this->assertSame($one, $count());
    }

    /**
     * With every relation the resource reads.
     */
    private function fullTask(): void
    {
        $task = $this->submittedTask();
        $task->attachments()->attach($this->fileOf($this->supervisor));
        $task->submissions->sole()->attachments()->attach($this->fileOf($this->rep));
        $task->submissions->sole()->update(['decided_by' => $this->supervisor->id]);
        $task->reassignments()->create(['from_id' => $this->otherRep->id, 'to_id' => $this->rep->id, 'reason' => 'سفر', 'previous_due_at' => now(), 'reassigned_by' => $this->supervisor->id]);
    }

    /**
     * @param  list<int>  $ids
     */
    private function assertListed(array $ids, string $query = ''): void
    {
        $this->assertSame($ids, $this->getJson(self::URL."?{$query}")->assertOk()->json('data.*.id'), $query);
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    private function input(array $change = []): array
    {
        return ['title' => 'زيارة المشفى', 'assignee_id' => $this->rep->id, 'due_at' => '2027-03-12T20:59:00Z', ...$change];
    }
}
