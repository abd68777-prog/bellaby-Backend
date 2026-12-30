<?php

namespace App\Models;

use App\Models\Concerns\ForbidsDeletion;
use Carbon\CarbonImmutable;
use Database\Factories\TaskReassignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task taken from one employee and given to another. What comes after it does
 * not count against the first.
 *
 * @property int $id
 * @property int $task_id
 * @property int $from_id
 * @property int $to_id
 * @property string $reason
 * @property CarbonImmutable $previous_due_at When it was due from the first.
 * @property int $reassigned_by
 * @property CarbonImmutable $created_at
 * @property User $from
 * @property User $to
 * @property User $reassigner
 */
#[Fillable(['task_id', 'from_id', 'to_id', 'reason', 'previous_due_at', 'reassigned_by'])]
class TaskReassignment extends Model
{
    use ForbidsDeletion;

    /** @use HasFactory<TaskReassignmentFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reassigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reassigned_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_due_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
