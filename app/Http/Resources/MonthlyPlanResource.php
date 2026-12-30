<?php

namespace App\Http\Resources;

use App\Enums\MonthState;
use App\Enums\PlanVersionStatus;
use App\Models\MonthlyPlan;
use App\Models\PlanTarget;
use App\Models\PlanVersion;
use App\Support\Dashboards\Target;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `MonthlyPlan`. Needs `MonthlyPlan::RELATIONS` loaded.
 *
 * @mixin MonthlyPlan
 */
class MonthlyPlanResource extends JsonResource
{
    /**
     * @param  array<int, int|float|null>  $actuals  By the row's id.
     */
    public function __construct(MonthlyPlan $plan, private readonly array $actuals, private readonly MonthState $monthState)
    {
        parent::__construct($plan);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pending = $this->pendingRevision;

        return [
            'department' => $this->department,
            'month' => $this->month,
            'version' => $this->current->version,
            'status' => $pending === null ? 'APPROVED' : 'REVISION_PENDING',
            'source_report_id' => $this->source_report_id,
            'targets' => $this->targets($this->current->standingTargets),
            'versions' => $this->versions->whereNotNull('version')->map(fn (PlanVersion $version): array => [
                'version' => $version->version,
                'reason' => $version->reason,
                'approved_by' => $version->decider === null ? null : new UserRefResource($version->decider),
                'approved_at' => $version->decided_at,
            ])->values()->all(),
            'pending_revision' => $pending === null ? null : [
                'id' => $pending->id,
                'reason' => $pending->reason,
                'targets' => $this->targets($pending->targets),
                'requested_by' => new UserRefResource($pending->requester),
                'requested_at' => $pending->requested_at,
            ],
            'is_final' => $this->monthState === MonthState::Closed,
            'month_status' => $this->monthState,
            'revisions_history' => $this->versions
                ->whereNotNull('requested_by')
                ->where('status', '!=', PlanVersionStatus::Pending)
                ->map(fn (PlanVersion $version): array => $version->only(['id', 'status', 'reason', 'decision_reason', 'requested_at', 'decided_at']))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, PlanTarget>  $targets
     * @return list<array<string, mixed>> The contract's `PlanTarget`.
     */
    private function targets(Collection $targets): array
    {
        return array_values($targets->map(function (PlanTarget $target): array {
            $row = $target->row;

            return [
                'row_id' => $row->id,
                'type' => $row->metric->type(),
                'metric' => $row->metric,
                ...$row->only(['region_id', 'agent_id', 'item_id', 'visit_point_type_id', 'specialty_id']),
                ...Target::of((float) $target->target, $this->actuals[$row->id] ?? null),
                'label' => $row->label(),
                'short_label' => $row->shortLabel(),
                'region' => $row->region?->only(['id', 'name']),
                'agent' => $row->agent === null ? null : [...$row->agent->only(['id', 'name']), 'governorates' => UserResource::governorates($row->agent)],
                'item' => $row->item === null ? null : new ItemRefResource($row->item),
                'visit_point_type' => $row->visitPointType === null ? null : new ListEntryResource($row->visitPointType),
                'specialty' => $row->specialty === null ? null : new ListEntryResource($row->specialty),
            ];
        })->all());
    }
}
