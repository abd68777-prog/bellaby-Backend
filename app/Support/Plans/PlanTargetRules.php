<?php

namespace App\Support\Plans;

use App\Enums\Department;
use App\Enums\ListKey;
use App\Enums\PlanMetric;
use App\Models\Agent;
use App\Models\Item;
use App\Models\ListEntry;
use App\Models\PlanRow;
use App\Models\Region;
use Illuminate\Validation\Rule;

/**
 * What the targets sent for a department must look like. `SavePlan` checks what
 * depends on the rows the plan has.
 */
final readonly class PlanTargetRules
{
    private const int MOST_ROWS = 500;

    /**
     * @param  mixed  $targets  As they were sent.
     * @param  string  $name  The field they were sent in.
     * @return array<string, mixed>
     */
    public static function for(Department $department, mixed $targets, string $name = 'targets'): array
    {
        $rowOf = fn (string $attribute): mixed => is_array($targets) ? $targets[explode('.', $attribute)[1]] ?? null : null;
        // A row the plan has is known by its id.
        $isNew = fn (string $attribute): bool => ! isset($rowOf($attribute)['row_id']);
        $metricOf = fn (string $attribute): ?PlanMetric => is_string($rowOf($attribute)['metric'] ?? null) ? PlanMetric::tryFrom($rowOf($attribute)['metric']) : null;

        $rules = [
            $name => ['required', 'list', 'max:'.self::MOST_ROWS],
            "{$name}.*" => ['array'],
            "{$name}.*.row_id" => ['nullable', 'integer', 'distinct'],
            "{$name}.*.target" => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'],
            "{$name}.*.metric" => Rule::forEach(fn (mixed $value, string $attribute): array => $isNew($attribute)
                ? ['required', Rule::in(array_column(PlanMetric::of($department), 'value'))]
                : ['nullable', 'string']),
            "{$name}.*.type" => Rule::forEach(fn (mixed $value, string $attribute): array => $isNew($attribute)
                ? ['required', ...$metricOf($attribute) === null ? [] : [Rule::in([$metricOf($attribute)->type()->value])]]
                : ['nullable', 'string']),
        ];

        foreach (PlanRow::DIMENSIONS as $dimension) {
            $rules["{$name}.*.{$dimension}"] = Rule::forEach(function (mixed $value, string $attribute) use ($dimension, $isNew, $metricOf): array {
                $metric = $metricOf($attribute);

                return match (true) {
                    ! $isNew($attribute), $metric === null => ['nullable', 'integer'],
                    in_array($dimension, $metric->dimensions(), true) => ['required', 'integer', self::known($dimension, $metric)],
                    $dimension === $metric->optionalDimension() => ['nullable', 'integer', self::known($dimension, $metric)],
                    default => ['prohibited'],
                };
            });
        }

        return $rules;
    }

    private static function known(string $dimension, PlanMetric $metric): mixed
    {
        return match ($dimension) {
            'agent_id' => Rule::exists(Agent::class, 'id')->where('is_active', true),
            'item_id' => Rule::exists(Item::class, 'id')->where('is_active', true)->where('type', $metric->itemType()->value),
            'visit_point_type_id' => Rule::exists(ListEntry::class, 'id')->where('is_active', true)->where('list_key', ListKey::VisitPointTypes->value),
            'specialty_id' => Rule::exists(ListEntry::class, 'id')->where('is_active', true)->where('list_key', ListKey::Specialties->value),
            default => Rule::exists(Region::class, 'id'),
        };
    }
}
