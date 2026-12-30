<?php

namespace App\Models;

use App\Enums\PlanVersionStatus;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\PlanVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A plan as it was first approved, or a revision of it. A revision holds all
 * the targets, not only what it changes.
 *
 * @property int $id
 * @property int $monthly_plan_id
 * @property ?int $version Null until it is approved.
 * @property PlanVersionStatus $status
 * @property ?string $reason
 * @property ?int $requested_by Null for the plan as it was first approved.
 * @property ?CarbonImmutable $requested_at
 * @property ?int $decided_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $decision_reason
 * @property ?int $on_behalf_of_id
 * @property MonthlyPlan $plan
 * @property Collection<int, PlanTarget> $targets
 * @property Collection<int, PlanTarget> $standingTargets
 * @property ?User $requester
 * @property ?User $decider
 * @property ?User $onBehalfOf
 */
#[Fillable(['monthly_plan_id', 'version', 'status', 'reason', 'requested_by', 'requested_at', 'decided_by', 'decided_at', 'decision_reason', 'on_behalf_of_id'])]
class PlanVersion extends Model
{
    use Auditable;

    /** @use HasFactory<PlanVersionFactory> */
    use HasFactory;

    /**
     * The permission that deciding on a revision takes.
     */
    public const string DECIDE = 'plans.approve';

    /**
     * What a notification and the inbox call it.
     */
    public function title(): string
    {
        return "{$this->plan->department->label()} · {$this->plan->month}";
    }

    /**
     * @return BelongsTo<MonthlyPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MonthlyPlan::class, 'monthly_plan_id');
    }

    /**
     * In the order they were sent, with a zero for each row it removes.
     *
     * @return HasMany<PlanTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(PlanTarget::class)->orderBy('id');
    }

    /**
     * Without the rows it removes.
     *
     * @return HasMany<PlanTarget, $this>
     */
    public function standingTargets(): HasMany
    {
        return $this->targets()->where('target', '>', 0);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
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
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return [
            'department' => $this->plan->department,
            'month' => $this->plan->month,
            ...$this->only(['version', 'status', 'reason', 'decision_reason']),
            'targets' => $this->targets()->pluck('target', 'plan_row_id')->map(fn (string $target, int $rowId): array => ['row_id' => $rowId, 'target' => $target])->values()->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => PlanVersionStatus::class, 'requested_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }
}
