<?php

namespace App\Http\Resources;

use App\Models\Customer;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Customer`. Needs `Customer::RELATIONS` and the sum
 * `openDeliveries as unpaid_value`.
 *
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $point = $this->visitPoint;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'normalized_name' => $this->normalized_name,
            'governorate' => $this->governorate->only(['id', 'name']),
            'phone' => $this->phone,
            'address' => $this->address,
            'agent' => ['id' => $this->agent->id, 'name' => $this->agent->name, 'governorates' => UserResource::governorates($this->agent)],
            'visit_point_id' => $this->visit_point_id,
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'first_delivery_at' => $this->first_delivery_at?->toIso8601ZuluString(),
            'unpaid_value' => Money::of($this->unpaid_value ?? '0'),
            'visit_point' => $point === null ? null : [
                'id' => $point->id,
                'name' => $point->name,
                'type' => new ListEntryResource($point->type),
                'last_visit_at' => $point->last_visit_at === null ? null : CarbonImmutable::parse($point->last_visit_at)->toIso8601ZuluString(),
            ],
            'last_delivery_at' => $this->last_delivery_at?->toIso8601ZuluString(),
        ];
    }
}
