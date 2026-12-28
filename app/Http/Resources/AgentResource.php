<?php

namespace App\Http\Resources;

use App\Models\Agent;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `Agent`. Needs `Agent::RELATIONS` and `withStockTotal()`.
 *
 * @mixin Agent
 */
class AgentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user === null ? null : new UserRefResource($this->user),
            'name' => $this->name,
            'contact_name' => $this->contact_name,
            'phone' => $this->phone,
            'governorates' => UserResource::governorates($this->resource),
            'address' => $this->address,
            'location_id' => $this->location?->id,
            'is_active' => $this->is_active,
            'show_on_site' => $this->show_on_site,
            'site_phone' => $this->site_phone,
            // Deliveries have no tables yet (BE-30).
            'unpaid_value' => null,
            'stock_total' => (int) $this->stock_total,
            'sales_value_month' => Money::of(0),
            'overdue_value' => null,
            // `AgentInput` has no field that sets one.
            'deactivation_reason' => null,
        ];
    }
}
