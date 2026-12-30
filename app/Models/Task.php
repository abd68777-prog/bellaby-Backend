<?php

namespace App\Models;

use App\Enums\Priority;
use App\Enums\SystemRole;
use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Enums\TaskSubmissionDecision;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Work that one employee gives another. Written by `App\Actions\SaveTask`.
 *
 * Being overdue is not a status: it is worked out from `due_at`.
 *
 * @property int $id
 * @property string $title
 * @property ?string $description
 * @property Priority $priority
 * @property TaskSource $source
 * @property TaskStatus $status
 * @property int $assigned_by
 * @property int $assignee_id
 * @property CarbonImmutable $due_at
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $overdue_settled_at When a decision left it open. It waits for another once this is empty again.
 * @property ?int $resolution_id
 * @property ?int $department_request_id
 * @property ?DepartmentRequest $departmentRequest
 * @property ?int $periodic_report_id
 * @property CarbonImmutable $created_at
 * @property User $assigner
 * @property User $assignee
 * @property ?TaskResolution $resolution
 * @property Collection<int, TaskSubmission> $submissions
 * @property Collection<int, TaskReassignment> $reassignments
 * @property Collection<int, Upload> $attachments
 */
#[Fillable(['title', 'description', 'priority', 'source', 'status', 'assigned_by', 'assignee_id', 'due_at', 'started_at', 'overdue_settled_at', 'resolution_id', 'department_request_id', 'periodic_report_id'])]
class Task extends Model
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * The permission to decide on an overdue one.
     */
    public const string RESOLVE = 'tasks.resolve_overdue';

    /**
     * Those that still ask something of someone.
     */
    public const array OPEN = [TaskStatus::New, TaskStatus::InProgress, TaskStatus::Submitted];

    /**
     * Those that wait for the assignee. Only they can be overdue: how long a
     * review takes is not the assignee's.
     */
    public const array WITH_ASSIGNEE = [TaskStatus::New, TaskStatus::InProgress];

    /**
     * What `App\Http\Resources\TaskResource` reads.
     */
    public const array RELATIONS = [
        'assigner', 'assignee', 'departmentRequest', 'attachments', 'submissions.attachments', 'submissions.decider',
        'resolution.decider', 'resolution.onBehalfOf', 'resolution.deduction', 'reassignments.from', 'reassignments.to', 'reassignments.reassigner',
    ];

    public function isWithAssignee(): bool
    {
        return in_array($this->status, self::WITH_ASSIGNEE, true);
    }

    public function isOverdue(): bool
    {
        return $this->isWithAssignee() && $this->isPastDue();
    }

    /**
     * To the second, as the database keeps it.
     */
    public function isPastDue(): bool
    {
        return $this->due_at->lessThan(now()->startOfSecond());
    }

    /**
     * Whether the accepted submission was sent in time. Null until there is one.
     */
    public function wasOnTime(): ?bool
    {
        return $this->submissions
            ->firstWhere('decision', TaskSubmissionDecision::Accepted)
            ?->submitted_at->lessThanOrEqualTo($this->due_at);
    }

    /**
     * The tasks the viewer gave or was given; all of them for the executive and
     * Monitoring; and for a delegate, those they may decide on: the overdue ones
     * and what the executive gave the heads of their reports' plans.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if (self::mayBeSeenWholeBy($viewer)) {
            return;
        }

        $query->where(function (Builder $any) use ($viewer): void {
            $any->where('tasks.assignee_id', $viewer->id)->orWhere('tasks.assigned_by', $viewer->id);

            if ($viewer->checkPermissionTo(self::RESOLVE)) {
                $any->orWhere(fn (Builder $overdue) => $overdue->overdue());
            }

            $delegator = $viewer->actingOnBehalfOf(PeriodicReport::DECIDE);

            if ($delegator !== null) {
                $any->orWhere(fn (Builder $planned) => $planned->where('tasks.source', TaskSource::Plan)->where('tasks.assigned_by', $delegator->id));
            }
        });
    }

    /**
     * On whose behalf a delegate decides on what was handed in. Null when they
     * may not, or need no delegation for it.
     */
    public function delegatorDecidingBy(User $user): ?User
    {
        if ($this->source !== TaskSource::Plan || $this->assigned_by === $user->id) {
            return null;
        }

        $delegator = $user->actingOnBehalfOf(PeriodicReport::DECIDE);

        return $delegator?->id === $this->assigned_by ? $delegator : null;
    }

    public static function mayBeSeenWholeBy(User $viewer): bool
    {
        return $viewer->hasAnyRole([SystemRole::Executive, SystemRole::Monitoring]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('tasks.status', self::OPEN);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('tasks.status', self::WITH_ASSIGNEE)->where('tasks.due_at', '<', now());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * What another department asked, that it was given for.
     *
     * @return BelongsTo<DepartmentRequest, $this>
     */
    public function departmentRequest(): BelongsTo
    {
        return $this->belongsTo(DepartmentRequest::class);
    }

    /**
     * The last decision about the present assignee while it was overdue.
     *
     * @return BelongsTo<TaskResolution, $this>
     */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(TaskResolution::class);
    }

    /**
     * @return HasMany<TaskSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(TaskSubmission::class)->orderBy('id');
    }

    /**
     * @return HasMany<TaskReassignment, $this>
     */
    public function reassignments(): HasMany
    {
        return $this->hasMany(TaskReassignment::class)->orderBy('id');
    }

    /**
     * @return BelongsToMany<Upload, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'task_attachments')->orderBy('uploads.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['title', 'description', 'priority', 'source', 'status', 'assigned_by', 'assignee_id', 'due_at', 'started_at', 'department_request_id']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'source' => TaskSource::class,
            'status' => TaskStatus::class,
            'assigned_by' => 'integer',
            'assignee_id' => 'integer',
            'due_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'overdue_settled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
