<?php

namespace Tests\Feature\Http\Controllers\DepartmentRequests;

use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Models\DepartmentRequest;
use App\Models\PeriodicReport;
use App\Models\Task;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Http\Controllers\PeriodicReports\PeriodicReportTestCase;

/**
 * The scientific office asks, and logistics answers. Today is Wednesday
 * 2027-03-10.
 */
class DepartmentRequestControllerTest extends PeriodicReportTestCase
{
    private const string REQUESTS = '/api/v1/department-requests';

    private User $logistics;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logistics = $this->person(SystemRole::Logistics, 'جاد', ['department' => Department::Logistics, 'is_department_head' => true]);
        $this->worker = $this->person(SystemRole::WarehouseWorker, 'باسم', ['department' => Department::Logistics, 'manager_id' => $this->logistics->id]);
        // A list leaves the tasks out, and whoever asked is not told of them.
        $this->withoutContractFields('data.*.linked_tasks', 'data.linked_tasks');
    }

    public function test_a_need_goes_from_the_report_to_its_end(): void
    {
        $report = $this->draftOf($this->scientificManager);
        $this->reviewed($report, ['needs_from_departments' => [['to_department' => 'LOGISTICS', 'description' => 'عينات أكثر', 'due_date' => '2027-03-20']]]);
        $request = DepartmentRequest::query()->sole();

        $this->signIn($this->logistics);
        $this->getJson(self::REQUESTS."/{$request->id}")->assertOk()
            ->assertJsonPath('data.status', 'OPEN')
            ->assertJsonPath('data.source_report_id', $report->id)
            ->assertJsonPath('data.handled_by', null)
            ->assertJsonPath('data.linked_tasks', []);
        $this->answer($request, 'ACCEPTED', 'خلال أسبوع')->assertOk()
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.reply', 'خلال أسبوع')
            ->assertJsonPath('data.reject_reason', null)
            ->assertJsonPath('data.handled_by.id', $this->logistics->id)
            ->assertJsonPath('data.decided_at', '2027-03-10T09:00:00Z');
        $this->assertTold($request, 'قُبل');
        $this->assertDatabaseHas('audit_logs', ['action' => 'department_request.decide', 'entity_id' => $request->id, 'user_id' => $this->logistics->id]);

        $taskId = $this->link($request)->assertCreated()
            ->assertJsonPath('data.source', 'DEPARTMENT_REQUEST')
            ->assertJsonPath('data.department_request', ['id' => $request->id, 'description' => 'عينات أكثر', 'from_department' => 'SCIENTIFIC_OFFICE'])
            ->json('data.id');
        $this->getJson("/api/v1/tasks?scope=assigned_by_me&department_request_id={$request->id}")->assertOk()->assertJsonPath('data.*.id', [$taskId]);
        $this->getJson(self::REQUESTS."/{$request->id}")->assertOk()
            ->assertJsonPath('data.linked_tasks_count', 1)
            ->assertJsonPath('data.linked_tasks.0.assignee.id', $this->worker->id);

        // Whoever asked sees where it stands, and nothing of the work.
        $this->signIn($this->scientificManager);
        $this->getJson(self::REQUESTS."/{$request->id}")->assertOk()
            ->assertJsonPath('data.status', 'IN_PROGRESS')
            ->assertJsonPath('data.linked_tasks_count', null)
            ->assertJsonMissingPath('data.linked_tasks');

        // Handed in is not finished yet.
        $this->signIn($this->worker);
        $submissionId = $this->postJson("/api/v1/tasks/{$taskId}/submissions", ['note' => 'جهّزتها'])->assertOk()->json('data.submissions.0.id');
        $this->signIn($this->logistics);
        $this->finish($request)->assertConflict()->assertJsonPath('code', 'linked_tasks_open');
        $this->postJson("/api/v1/tasks/{$taskId}/submissions/{$submissionId}/decision", ['decision' => 'ACCEPTED'])->assertOk();

        $this->finish($request, 'سُلّمت')->assertOk()
            ->assertJsonPath('data.status', 'DONE')
            ->assertJsonPath('data.reply', 'خلال أسبوع')
            ->assertJsonPath('data.completion_note', 'سُلّمت')
            ->assertJsonPath('data.completed_at', '2027-03-10T09:00:00Z');
        $this->assertTold($request, 'أُنجز');
        $this->assertDatabaseHas('audit_logs', ['action' => 'department_request.complete', 'entity_id' => $request->id]);
    }

    public function test_a_rejection_says_why(): void
    {
        $request = $this->request();
        $this->signIn($this->logistics);

        $this->answer($request, 'REJECTED')->assertUnprocessable()->assertJsonValidationErrors('reply');
        $this->answer($request, 'MAYBE')->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->answer($request, 'REJECTED', str_repeat('أ', 1001))->assertUnprocessable()->assertJsonValidationErrors('reply');
        $this->answer($request, 'REJECTED', 'لا رصيد')->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.reply', 'لا رصيد')
            ->assertJsonPath('data.reject_reason', 'لا رصيد');
        $this->assertTold($request, 'رُفض');
    }

    #[DataProvider('steps')]
    public function test_each_step_has_its_time(DeptRequestStatus $status, int $decision, int $completion): void
    {
        $this->signIn($this->logistics);

        foreach ([[$decision, fn (DepartmentRequest $request) => $this->answer($request, 'ACCEPTED')], [$completion, fn (DepartmentRequest $request) => $this->finish($request)]] as [$expected, $step]) {
            $response = $step($this->request(['status' => $status]))->assertStatus($expected);

            if ($expected === 409) {
                $response->assertJsonPath('code', 'invalid_status');
            }
        }
    }

    /**
     * @return array<string, array{DeptRequestStatus, int, int}>
     */
    public static function steps(): array
    {
        return [
            'open' => [DeptRequestStatus::Open, 200, 409],
            'in progress' => [DeptRequestStatus::InProgress, 409, 200],
            'done' => [DeptRequestStatus::Done, 409, 409],
            'rejected' => [DeptRequestStatus::Rejected, 409, 409],
        ];
    }

    public function test_only_the_head_of_the_department_asked_answers(): void
    {
        $open = $this->request();
        $accepted = $this->request(['status' => DeptRequestStatus::InProgress]);
        $colleague = $this->person(SystemRole::Logistics, 'رائد', ['department' => Department::Logistics]);

        foreach ([[$colleague, 403], [$this->scientificManager, 403], [$this->executive, 403], [$this->salesManager, 404]] as [$user, $status]) {
            $this->signIn($user);
            $this->answer($open, 'ACCEPTED')->assertStatus($status);
            $this->finish($accepted)->assertStatus($status);
        }

        // Without the permission, whatever the department.
        $this->signIn($this->worker);
        $this->getJson(self::REQUESTS)->assertForbidden();
        $this->getJson(self::REQUESTS."/{$open->id}")->assertForbidden();
        $this->answer($open, 'ACCEPTED')->assertForbidden();
        $this->finish($accepted)->assertForbidden();

        app('auth')->forgetGuards();
        $this->getJson(self::REQUESTS)->assertUnauthorized();
        $this->getJson(self::REQUESTS."/{$open->id}")->assertUnauthorized();
        $this->answer($open, 'ACCEPTED')->assertUnauthorized();
        $this->finish($accepted)->assertUnauthorized();
    }

    public function test_a_department_sees_what_it_is_asked_and_its_head_what_it_asks(): void
    {
        $incoming = $this->request();
        $outgoing = $this->request(['from_department' => Department::Logistics, 'to_department' => Department::It]);
        $other = $this->request(['from_department' => Department::Sales, 'to_department' => Department::Accounting]);
        $colleague = $this->person(SystemRole::Logistics, 'رائد', ['department' => Department::Logistics]);

        foreach ([
            [$this->logistics, [$incoming, $outgoing], [$incoming], [$outgoing]],
            [$colleague, [$incoming], [$incoming], []],
            [$this->scientificManager, [$incoming], [], [$incoming]],
            [$this->monitor, [], [], []],
            [$this->executive, [$incoming, $outgoing, $other], [], []],
        ] as [$user, $all, $in, $out]) {
            $this->signIn($user);
            $this->assertListed($all);
            $this->assertListed($in, 'direction=incoming');
            $this->assertListed($out, 'direction=outgoing');
        }

        $this->getJson(self::REQUESTS."/{$other->id}")->assertOk()->assertJsonPath('data.linked_tasks', []);
        $this->signIn($colleague);
        $this->getJson(self::REQUESTS."/{$incoming->id}")->assertOk();
        $this->getJson(self::REQUESTS."/{$outgoing->id}")->assertNotFound();
    }

    public function test_the_list_is_filtered(): void
    {
        // The day is over at midnight in Damascus.
        $this->travelTo('2027-03-10 21:00:00');
        $late = $this->request(['due_date' => '2027-03-10', 'description' => 'عينات حليب']);
        $today = $this->request(['due_date' => '2027-03-11', 'status' => DeptRequestStatus::InProgress]);
        $undated = $this->request();
        $done = $this->request(['due_date' => '2027-03-01', 'status' => DeptRequestStatus::Done]);
        $ofSales = $this->request(['from_department' => Department::Sales]);
        $this->signIn($this->logistics);

        $this->assertListed([$late], 'overdue=true');
        $this->assertListed([$today, $undated, $done, $ofSales], 'overdue=false');
        $this->assertListed([$today], 'status=IN_PROGRESS');
        $this->assertListed([$ofSales], 'department=SALES');
        $this->assertListed([$ofSales], 'direction=incoming&department=SALES');
        $this->assertListed([$late], 'q='.urlencode('حليب'));
        $this->getJson(self::REQUESTS."/{$late->id}")->assertJsonPath('data.is_overdue', true);
        $this->getJson(self::REQUESTS."/{$today->id}")->assertJsonPath('data.is_overdue', false);
        $this->getJson(self::REQUESTS.'?direction=sideways')->assertUnprocessable()->assertJsonValidationErrors('direction');
    }

    public function test_the_newest_comes_first(): void
    {
        $older = $this->request(['created_at' => '2027-03-01 09:00:00']);
        $newer = $this->request();
        $this->signIn($this->logistics);

        $this->getJson(self::REQUESTS)->assertOk()->assertJsonPath('data.*.id', [$newer->id, $older->id]);
    }

    public function test_the_list_takes_no_query_for_each_request(): void
    {
        $this->request(['handled_by' => $this->logistics->id]);
        $this->signIn($this->logistics);
        $this->getJson(self::REQUESTS)->assertOk();
        $this->getConnection()->enableQueryLog();
        $this->getJson(self::REQUESTS)->assertOk();
        $queries = count($this->getConnection()->getQueryLog());

        for ($i = 0; $i < 3; $i++) {
            Task::factory()->create(['department_request_id' => $this->request(['handled_by' => User::factory()->create()->id])->id]);
        }

        $this->getConnection()->flushQueryLog();
        $this->getJson(self::REQUESTS)->assertOk()->assertJsonCount(4, 'data');
        $this->assertCount($queries, $this->getConnection()->getQueryLog());
    }

    public function test_a_task_is_for_a_request_the_head_accepted(): void
    {
        $this->signIn($this->logistics);

        foreach ([DeptRequestStatus::Open, DeptRequestStatus::Done, DeptRequestStatus::Rejected] as $status) {
            $this->link($this->request(['status' => $status]))->assertUnprocessable()->assertJsonValidationErrors('department_request_id');
        }

        $this->link($this->request(['status' => DeptRequestStatus::InProgress, 'to_department' => Department::It]))
            ->assertUnprocessable()->assertJsonValidationErrors('department_request_id');

        // The executive gives tasks to everyone, but the request is not theirs.
        $this->signIn($this->executive);
        $this->link($this->request(['status' => DeptRequestStatus::InProgress]))->assertUnprocessable()->assertJsonValidationErrors('department_request_id');
        $this->assertDatabaseEmpty('tasks');
    }

    public function test_the_work_stays_in_the_department(): void
    {
        $request = $this->request(['status' => DeptRequestStatus::InProgress]);
        $outsider = $this->person(SystemRole::WarehouseWorker, 'غريب', ['department' => Department::Sales, 'manager_id' => $this->logistics->id]);
        $other = $this->person(SystemRole::WarehouseWorker, 'نادر', ['department' => Department::Logistics, 'manager_id' => $this->logistics->id]);
        $this->signIn($this->logistics);

        $this->link($request, $outsider)->assertUnprocessable()->assertJsonPath('code', 'assignee_not_allowed');
        $id = $this->link($request)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/tasks/{$id}/reassign", ['assignee_id' => $outsider->id, 'reason' => 'إجازة'])->assertUnprocessable()->assertJsonPath('code', 'assignee_not_allowed');
        $this->postJson("/api/v1/tasks/{$id}/reassign", ['assignee_id' => $other->id, 'reason' => 'إجازة'])->assertOk()->assertJsonPath('data.department_request_id', $request->id);
    }

    public function test_a_task_the_executive_closed_does_not_hold_the_request(): void
    {
        $request = $this->request(['status' => DeptRequestStatus::InProgress]);
        Task::factory()->create(['source' => TaskSource::DepartmentRequest, 'department_request_id' => $request->id, 'status' => TaskStatus::Resolved]);
        $this->signIn($this->logistics);

        $this->finish($request)->assertOk();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function request(array $attributes = []): DepartmentRequest
    {
        return DepartmentRequest::factory()->create([
            'from_department' => Department::ScientificOffice,
            'to_department' => Department::Logistics,
            'source_report_id' => PeriodicReport::factory()->state(['author_id' => $this->scientificManager->id]),
            ...$attributes,
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function answer(DepartmentRequest $request, string $decision, ?string $reply = null): TestResponse
    {
        return $this->postJson(self::REQUESTS."/{$request->id}/decision", ['decision' => $decision, 'reply' => $reply]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function finish(DepartmentRequest $request, ?string $note = null): TestResponse
    {
        return $this->postJson(self::REQUESTS."/{$request->id}/complete", $note === null ? [] : ['reply' => $note]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function link(DepartmentRequest $request, ?User $assignee = null): TestResponse
    {
        return $this->postJson('/api/v1/tasks', [
            'title' => 'جهّز العينات',
            'assignee_id' => ($assignee ?? $this->worker)->id,
            'due_at' => '2027-03-15T20:59:00Z',
            'department_request_id' => $request->id,
        ]);
    }

    private function assertTold(DepartmentRequest $request, string $outcome): void
    {
        Notification::assertSentTo($this->scientificManager, UserNotification::class, fn (UserNotification $sent): bool => $sent->type === NotificationType::DepartmentRequestDecided
            && $sent->refId === $request->id
            && str_starts_with($sent->body, $outcome));
    }

    /**
     * @param  list<DepartmentRequest>  $expected
     */
    private function assertListed(array $expected, string $query = ''): void
    {
        $ids = $this->getJson(self::REQUESTS."?{$query}")->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing(array_column($expected, 'id'), $ids, $query);
    }
}
