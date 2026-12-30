<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\DeductionSource;
use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Enums\ErrorCode;
use App\Enums\NotificationType;
use App\Enums\Priority;
use App\Enums\TaskResolutionAction;
use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Enums\TaskSubmissionDecision;
use App\Exceptions\ApiException;
use App\Http\Resources\UserRefResource;
use App\Models\Deduction;
use App\Models\DepartmentRequest;
use App\Models\PeriodicReport;
use App\Models\Task;
use App\Models\TaskResolution;
use App\Models\TaskSubmission;
use App\Models\User;
use App\Notifications\UserNotification;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a task, and takes it from one step to the next. Every step locks the
 * task first, so that two requests cannot both take it.
 */
final readonly class SaveTask
{
    public function __construct(
        private SaveDeduction $deductions,
        private BusinessCalendar $calendar,
    ) {}

    /**
     * @param  array{title: string, description?: ?string, priority?: ?string, assignee_id: int|string, due_at: string, department_request_id?: int|string|null, attachments?: ?list<string>}  $data  Validated.
     *
     * @throws ApiException When the assignee is not of the user's team, or the request is not theirs to work on.
     */
    public function create(User $assigner, array $data): Task
    {
        return DB::transaction(function () use ($assigner, $data): Task {
            $request = isset($data['department_request_id']) ? $this->requestOf($assigner, (int) $data['department_request_id']) : null;
            $assignee = $this->assigneeOf($assigner, (int) $data['assignee_id'], within: $request?->to_department);
            $task = Task::query()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? Priority::Normal,
                'source' => $request === null ? TaskSource::Manual : TaskSource::DepartmentRequest,
                'department_request_id' => $request?->id,
                'status' => TaskStatus::New,
                'assigned_by' => $assigner->id,
                'assignee_id' => $assignee->id,
                'due_at' => $this->moment($data['due_at']),
            ]);
            $task->attachments()->sync($data['attachments'] ?? []);
            $task->recordAudit(AuditAction::TaskCreate, after: $task->auditSnapshot());
            $this->tell($assignee, NotificationType::TaskAssigned, $task);

            return $task;
        });
    }

    /**
     * What an approved periodic report asks for: an item of its plan, or what
     * the executive wants followed up. The report settles who does it.
     */
    public function createFromReport(PeriodicReport $report, User $assigner, User $assignee, string $title, CarbonImmutable $dueAt, ?string $followUp = null): Task
    {
        return DB::transaction(function () use ($report, $assigner, $assignee, $title, $dueAt, $followUp): Task {
            $task = Task::query()->create([
                'title' => $title,
                'description' => $followUp,
                'priority' => Priority::Normal,
                'source' => $followUp === null ? TaskSource::Plan : TaskSource::FollowUp,
                'status' => TaskStatus::New,
                'assigned_by' => $assigner->id,
                'assignee_id' => $assignee->id,
                'due_at' => $dueAt,
                'periodic_report_id' => $report->id,
            ]);
            $task->recordAudit(AuditAction::TaskCreate, after: $task->auditSnapshot());
            $this->tell($assignee, NotificationType::TaskAssigned, $task);

            return $task;
        });
    }

    /**
     * @throws ApiException
     */
    public function start(User $user, Task $task): Task
    {
        return $this->change($task, function (Task $task) use ($user): void {
            $this->ensureIs($user, $task->assignee_id);
            $this->ensureStatus($task, [TaskStatus::New]);

            $task->audited(AuditAction::TaskStart, fn () => $task->update(['status' => TaskStatus::InProgress, 'started_at' => now()]));
        });
    }

    /**
     * Hands the work in. A task need not be started first.
     *
     * @param  array{note?: ?string, attachments?: ?list<string>}  $data  Validated.
     *
     * @throws ApiException
     */
    public function submit(User $user, Task $task, array $data): Task
    {
        return $this->change($task, function (Task $task) use ($user, $data): void {
            $this->ensureIs($user, $task->assignee_id);
            $this->ensureStatus($task, Task::WITH_ASSIGNEE);

            $task->audited(AuditAction::TaskSubmit, function () use ($user, $task, $data): void {
                $submission = $task->submissions()->create([
                    'submitted_by' => $user->id,
                    'note' => $data['note'] ?? null,
                    'submitted_at' => now(),
                ]);
                $submission->attachments()->sync($data['attachments'] ?? []);
                $task->update(['status' => TaskStatus::Submitted]);
            });

            $this->tell($task->assigner, NotificationType::TaskSubmitted, $task);
        });
    }

    /**
     * A rejected submission leaves the task with the assignee, and overdue when
     * its time has passed: it was not accepted before then. The executive's
     * delegate decides too on what a head does of their report's plan.
     *
     * @param  array{decision: string, reason?: ?string}  $data  Validated.
     *
     * @throws ApiException
     */
    public function decide(User $user, Task $task, TaskSubmission $submission, array $data): Task
    {
        return $this->change($task, function (Task $task) use ($user, $submission, $data): void {
            $onBehalfOf = $task->delegatorDecidingBy($user);

            if ($onBehalfOf === null) {
                $this->ensureIs($user, $task->assigned_by);
            } elseif ($task->assignee_id === $user->id) {
                throw new ApiException(ErrorCode::SelfDecisionForbidden);
            }

            $submission->refresh();

            if ($task->status !== TaskStatus::Submitted || $submission->decision !== null) {
                $this->refuse($task);
            }

            $decision = TaskSubmissionDecision::from($data['decision']);
            $isAccepted = $decision === TaskSubmissionDecision::Accepted;

            $submission->audited(AuditAction::TaskSubmissionDecide, fn () => $submission->update([
                'decision' => $decision,
                'reject_reason' => $isAccepted ? null : $data['reason'] ?? null,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]), $onBehalfOf);
            // Late again, it waits for a decision again.
            $task->update($isAccepted
                ? ['status' => TaskStatus::Approved]
                : ['status' => TaskStatus::InProgress, 'overdue_settled_at' => null]);

            $this->tell($task->assignee, NotificationType::TaskDecided, $task);
        });
    }

    /**
     * Gives the task to someone else, as new. A task whose time has passed needs
     * another, or they would get it late.
     *
     * @param  array{assignee_id: int|string, reason: string, due_at?: ?string}  $data  Validated.
     *
     * @throws ApiException
     * @throws ValidationException
     */
    public function reassign(User $user, Task $task, array $data): Task
    {
        return $this->change($task, function (Task $task) use ($user, $data): void {
            $this->ensureIs($user, $task->assigned_by);
            $this->ensureStatus($task, Task::WITH_ASSIGNEE);
            $assignee = $this->assigneeOf($user, (int) $data['assignee_id'], except: $task->assignee_id, within: $task->departmentRequest?->to_department);

            if (! isset($data['due_at']) && $task->isPastDue()) {
                throw ValidationException::withMessages(['due_at' => __('validation.custom.due_at.needed_when_past')]);
            }

            $before = $task->only(['assignee_id', 'status', 'due_at']);

            $task->reassignments()->create([
                'from_id' => $task->assignee_id,
                'to_id' => $assignee->id,
                'reason' => $data['reason'],
                'previous_due_at' => $task->due_at,
                'reassigned_by' => $user->id,
            ]);
            $task->update([
                'assignee_id' => $assignee->id,
                'status' => TaskStatus::New,
                'started_at' => null,
                'due_at' => isset($data['due_at']) ? $this->moment($data['due_at']) : $task->due_at,
                'overdue_settled_at' => null,
                'resolution_id' => null,
            ]);
            $task->recordAudit(AuditAction::TaskReassign, $before, [...$task->only(['assignee_id', 'status', 'due_at']), 'reason' => $data['reason']]);

            $this->tell($assignee, NotificationType::TaskAssigned, $task);
        });
    }

    /**
     * Decides on an overdue task. A deduction alone leaves it open and overdue.
     *
     * @param  array{action: string, reason: string, deduction_amount?: ?string}  $data  Validated.
     *
     * @throws ApiException
     */
    public function resolve(User $user, Task $task, array $data): Task
    {
        return $this->change($task, function (Task $task) use ($user, $data): void {
            $user->ensureMayDecide(Task::RESOLVE, $task->assignee_id);

            if (! $task->isOverdue()) {
                $this->refuse($task);
            }

            $action = TaskResolutionAction::from($data['action']);
            $deduction = $action->deducts()
                ? $this->deductions->create($user, [
                    'user_id' => $task->assignee_id,
                    'month' => $this->calendar->currentMonth(),
                    'amount' => (string) ($data['deduction_amount'] ?? ''),
                    'source' => DeductionSource::Task,
                    'reason' => $data['reason'],
                    'task_id' => $task->id,
                ])
                : null;

            $this->recordResolution($user, $task, $action, $data['reason'], $deduction);
        });
    }

    /**
     * A deduction for an overdue task, made among the deductions. For the task
     * it is the same decision as one made on it.
     *
     * @param  array{user_id: int|string, month: string, amount: string, source: string, reason: string, task_id: int|string}  $data  Validated.
     *
     * @throws ApiException When the month is closed or has not begun.
     * @throws ValidationException When the task was handed in or passed on meanwhile.
     */
    public function deduct(User $user, array $data): Deduction
    {
        return DB::transaction(function () use ($user, $data): Deduction {
            $task = Task::query()->overdue()->where('assignee_id', $data['user_id'])->lockForUpdate()->find($data['task_id']);

            if ($task === null) {
                throw ValidationException::withMessages(['task_id' => __('validation.exists', ['attribute' => __('validation.attributes.task_id')])]);
            }

            $deduction = $this->deductions->create($user, [...$data, 'task_id' => $task->id]);
            $this->recordResolution($user, $task, TaskResolutionAction::Deduct, $data['reason'], $deduction);

            return $deduction;
        });
    }

    /**
     * Once decided on, the task waits for no other decision.
     */
    private function recordResolution(User $user, Task $task, TaskResolutionAction $action, string $reason, ?Deduction $deduction): void
    {
        $onBehalfOf = $user->actingOnBehalfOf(Task::RESOLVE);
        $statusBefore = $task->status;
        $resolution = TaskResolution::query()->create([
            'task_id' => $task->id,
            'assignee_id' => $task->assignee_id,
            'action' => $action,
            'reason' => $reason,
            'deduction_id' => $deduction?->id,
            'decided_by' => $user->id,
            'on_behalf_of_id' => $onBehalfOf?->id,
        ]);
        $task->update([
            'resolution_id' => $resolution->id,
            'overdue_settled_at' => now(),
            'status' => $action->closes() ? TaskStatus::Resolved : $task->status,
        ]);

        // The deduction has a record of its own, without its amount.
        $task->recordAudit(
            AuditAction::TaskResolve,
            ['status' => $statusBefore],
            ['status' => $task->status, 'action' => $action, 'reason' => $reason],
            $onBehalfOf,
        );
    }

    /**
     * @param  Closure(Task): void  $step  Takes the task as it is once locked.
     */
    private function change(Task $task, Closure $step): Task
    {
        return DB::transaction(function () use ($task, $step): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($task->id);
            $step($task);

            return $task;
        });
    }

    /**
     * Locked, so that it is not completed while a task is given for it.
     *
     * @throws ApiException
     */
    private function requestOf(User $assigner, int $id): DepartmentRequest
    {
        $request = DepartmentRequest::query()->lockForUpdate()->find($id);

        if ($request === null || ! $request->isAnsweredBy($assigner)) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'department_request_id', __('validation.exists', ['attribute' => __('validation.attributes.department_request_id')]));
        }

        if ($request->status !== DeptRequestStatus::InProgress) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'department_request_id', __('validation.department_request_in_progress'));
        }

        return $request;
    }

    /**
     * @param  ?Department  $within  Whose people alone may be given it: a request is the work of the department asked.
     *
     * @throws ApiException
     */
    private function assigneeOf(User $assigner, int $id, ?int $except = null, ?Department $within = null): User
    {
        $assignee = $id === $except ? null : User::query()
            ->assignableBy($assigner)
            ->when($within !== null, fn (Builder $users) => $users->where('users.department', $within))
            ->find($id);

        return $assignee ?? throw ApiException::forField(ErrorCode::AssigneeNotAllowed, 'assignee_id');
    }

    /**
     * @throws ApiException
     */
    private function ensureIs(User $user, int $id): void
    {
        if ($user->id !== $id) {
            throw new ApiException(ErrorCode::Forbidden);
        }
    }

    /**
     * @param  list<TaskStatus>  $allowed
     *
     * @throws ApiException
     */
    private function ensureStatus(Task $task, array $allowed): void
    {
        if (! in_array($task->status, $allowed, true)) {
            $this->refuse($task);
        }
    }

    /**
     * Says where the task stands, and who brought it there.
     *
     * @throws ApiException
     */
    private function refuse(Task $task): never
    {
        $last = $task->submissions->last();

        [$by, $at] = match ($task->status) {
            TaskStatus::New => [null, null],
            // Started, or sent back by a rejection since then.
            TaskStatus::InProgress => $last?->decided_at !== null && ($task->started_at === null || $last->decided_at->greaterThanOrEqualTo($task->started_at))
                ? [$last->decider, $last->decided_at]
                : [$task->assignee, $task->started_at],
            TaskStatus::Submitted => [$task->assignee, $last?->submitted_at],
            TaskStatus::Approved => [$last?->decider, $last?->decided_at],
            TaskStatus::Resolved => [$task->resolution?->decider, $task->resolution?->created_at],
        };

        throw new ApiException(ErrorCode::InvalidStatus, details: [
            'current_status' => $task->status,
            'changed_by' => $by === null ? null : new UserRefResource($by),
            'changed_at' => $at?->toIso8601ZuluString(),
        ]);
    }

    private function moment(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->utc();
    }

    private function tell(User $user, NotificationType $type, Task $task): void
    {
        if (! $user->isDeactivated()) {
            $user->notify((new UserNotification($type, $task->title, $task->id))->afterCommit());
        }
    }
}
