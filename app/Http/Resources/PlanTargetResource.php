<?php

namespace App\Http\Resources;

use App\Models\PlanRow;
use App\Support\Dashboards\Target;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `PlanTarget`. Needs `PlanRow::RELATIONS` loaded. A row that no
 * plan holds yet has no id.
 *
 * @mixin PlanRow
 */
class PlanTargetResource extends JsonResource
{
    public function __construct(PlanRow $row, private readonly float $target, private readonly int|float|null $actual)
    {
        parent::__construct($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'row_id' => $this->id,
            'type' => $this->metric->type(),
            'metric' => $this->metric,
            ...$this->resource->only(PlanRow::DIMENSIONS),
            ...Target::of($this->target, $this->actual),
            'label' => $this->resource->label(),
            'short_label' => $this->resource->shortLabel(),
            'region' => $this->region?->only(['id', 'name']),
            'agent' => $this->agent === null ? null : [...$this->agent->only(['id', 'name']), 'governorates' => UserResource::governorates($this->agent)],
            'item' => $this->item === null ? null : new ItemRefResource($this->item),
            'visit_point_type' => $this->visitPointType === null ? null : new ListEntryResource($this->visitPointType),
            'specialty' => $this->specialty === null ? null : new ListEntryResource($this->specialty),
        ];
    }
}
