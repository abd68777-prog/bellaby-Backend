<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `PendingDecision`.
 *
 * @property array<string, mixed> $resource A row of App\Support\PendingDecisions\PendingDecisions.
 */
class PendingDecisionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource,
            'requested_by' => $this->resource['requested_by']?->only(['id', 'name']),
            'meta' => (object) $this->resource['meta'],
        ];
    }
}
