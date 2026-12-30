<?php

namespace App\Models;

use App\Enums\TaskSubmissionDecision;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\TaskSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Work handed in for a task, and what its assigner made of it.
 *
 * @property int $id
 * @property int $task_id
 * @property int $submitted_by
 * @property ?string $note
 * @property CarbonImmutable $submitted_at
 * @property ?TaskSubmissionDecision $decision
 * @property ?string $reject_reason
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?User $decider
 * @property Collection<int, Upload> $attachments
 */
#[Fillable(['task_id', 'submitted_by', 'note', 'submitted_at', 'decision', 'reject_reason', 'decided_by', 'decided_at'])]
class TaskSubmission extends Model
{
    use Auditable;
    use ForbidsDeletion;

    /** @use HasFactory<TaskSubmissionFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsToMany<Upload, $this>
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Upload::class, 'task_submission_attachments')->orderBy('uploads.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return $this->only(['task_id', 'submitted_by', 'note', 'submitted_at', 'decision', 'reject_reason']);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'decision' => TaskSubmissionDecision::class,
            'decided_at' => 'immutable_datetime',
        ];
    }
}
