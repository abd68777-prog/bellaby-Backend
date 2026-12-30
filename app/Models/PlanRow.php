<?php

namespace App\Models;

use App\Enums\PlanMetric;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a target is about, the same in every version of the plan: the contract's
 * `row_id`.
 *
 * @property int $id
 * @property int $monthly_plan_id
 * @property PlanMetric $metric
 * @property ?int $region_id
 * @property ?int $agent_id
 * @property ?int $item_id
 * @property ?int $visit_point_type_id
 * @property ?int $specialty_id
 * @property ?Region $region
 * @property ?Agent $agent
 * @property ?Item $item
 * @property ?ListEntry $visitPointType
 * @property ?ListEntry $specialty
 */
#[Fillable(['monthly_plan_id', 'metric', 'region_id', 'agent_id', 'item_id', 'visit_point_type_id', 'specialty_id'])]
class PlanRow extends Model
{
    public const array DIMENSIONS = ['region_id', 'agent_id', 'item_id', 'visit_point_type_id', 'specialty_id'];

    public const array RELATIONS = ['region', 'agent.governorates', 'item', 'visitPointType', 'specialty'];

    public $timestamps = false;

    /**
     * What it counts, the same for the like of it in another month's plan.
     */
    public function identity(): string
    {
        return implode(':', [$this->metric->value, ...array_map(fn (string $dimension): string => (string) $this->{$dimension}, self::DIMENSIONS)]);
    }

    /**
     * The names of what it is about. Needs `RELATIONS` loaded, as does the next.
     */
    public function label(): string
    {
        $names = array_filter([$this->item?->name, $this->agent?->name, $this->visitPointType?->name, $this->specialty?->name, $this->region?->name]);

        return $names === [] ? $this->metric->label() : implode(' — ', $names);
    }

    /**
     * One name, for the axis of a chart.
     */
    public function shortLabel(): string
    {
        return $this->item->name ?? $this->agent->name ?? $this->specialty->name ?? $this->visitPointType->name ?? $this->region->name ?? $this->metric->label();
    }

    /**
     * @return BelongsTo<Region, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function visitPointType(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class);
    }

    /**
     * @return BelongsTo<ListEntry, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(ListEntry::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['metric' => PlanMetric::class, ...array_fill_keys(self::DIMENSIONS, 'integer')];
    }
}
