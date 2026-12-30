<?php

namespace App\Models;

use App\Enums\TaskResolutionAction;
use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\TaskResolutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A decision on an overdue task. A task may have several.
 *
 * @property int $id
 * @property int $task_id
 * @property int $assignee_id Whom it was about.
 * @property TaskResolutionAction $action
 * @property string $reason
 * @property ?int $deduction_id
 * @property int $decided_by
 * @property ?int $on_behalf_of_id
 * @property CarbonImmutable $created_at
 * @property ?Deduction $deduction
 * @property User $decider
 * @property ?User $onBehalfOf
 */
#[Fillable(['task_id', 'assignee_id', 'action', 'reason', 'deduction_id', 'decided_by', 'on_behalf_of_id'])]
class TaskResolution extends Model
{
    use ForbidsDeletion;

    /** @use HasFactory<TaskResolutionFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<Deduction, $this>
     */
    public function deduction(): BelongsTo
    {
        return $this->belongsTo(Deduction::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => TaskResolutionAction::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
