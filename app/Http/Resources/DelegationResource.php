<?php

namespace App\Http\Resources;

use App\Models\Delegation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Delegation`.
 *
 * @mixin Delegation
 */
class DelegationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'delegate' => new UserRefResource($this->delegate),
            'from' => $this->starts_on->toDateString(),
            'to' => $this->ends_on->toDateString(),
            'ended_at' => $this->ended_at,
            'created_by' => new UserRefResource($this->delegator),
            'is_current' => $this->isCurrent(),
        ];
    }
}
