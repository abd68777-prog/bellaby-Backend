<?php

namespace App\Http\Resources;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Location`.
 *
 * @mixin Location
 */
class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $agent = $this->agent;
        $holder = $this->type === LocationType::Agent ? $this->agentUser : $this->user;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->displayName(),
            'agent' => $agent === null ? null : ['id' => $agent->id, 'name' => $agent->name, 'governorates' => UserResource::governorates($agent)],
            'user' => $holder === null ? null : new UserRefResource($holder),
            'is_active' => $this->is_active,
        ];
    }
}
