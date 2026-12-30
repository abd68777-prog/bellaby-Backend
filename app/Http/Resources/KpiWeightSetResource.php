<?php

namespace App\Http\Resources;

use App\Enums\Kpi;
use App\Models\KpiWeightSet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `KpiWeightSet`.
 *
 * @mixin KpiWeightSet
 */
class KpiWeightSetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $weights = $this->orderedWeights();

        return [
            'role_key' => $this->role_key,
            'effective_month' => $this->effective_month,
            'weights' => array_map(fn (Kpi $kpi): array => [
                'kpi_key' => $kpi,
                'label' => $kpi->label(),
                'weight' => $weights[$kpi->value],
            ], Kpi::of($this->role_key)),
        ];
    }
}
