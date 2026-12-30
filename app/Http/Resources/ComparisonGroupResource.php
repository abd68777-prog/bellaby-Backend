<?php

namespace App\Http\Resources;

use App\Models\ComparisonGroupVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `ComparisonGroup`.
 *
 * @mixin ComparisonGroupVersion
 */
class ComparisonGroupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->comparison_group_id,
            'name' => $this->name,
            'effective_month' => $this->set->effective_month,
            'role_keys' => $this->role_keys,
            'user_ids' => $this->users->modelKeys(),
            'agent_coefficient' => (float) $this->agent_coefficient,
            'users' => UserRefResource::collection($this->users),
        ];
    }
}
