<?php

namespace App\Http\Resources;

use App\Models\VisitPoint;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The contract's `VisitPoint`. Needs a query made `withDetails()`.
 *
 * @mixin VisitPoint
 */
class VisitPointResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $customer = $this->customer;
        $time = fn (?string $value): ?string => $value === null ? null : CarbonImmutable::parse($value)->toIso8601ZuluString();
        $attributes = $this->resource->getAttributes();

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'type' => new ListEntryResource($this->type),
            'specialty' => $this->specialty === null ? null : new ListEntryResource($this->specialty),
            'name' => $this->name,
            'normalized_name' => $this->normalized_name,
            'phone' => $this->phone,
            'governorate' => $this->governorate->only(['id', 'name']),
            'address' => $this->address,
            'location' => ['lat' => $this->lat, 'lng' => $this->lng, 'accuracy_m' => $this->accuracy_m, 'is_mock' => $this->is_mock],
            'status' => $this->status,
            'review_state' => $this->review_state,
            'merged_into_id' => $this->merged_into_id,
            'customer_id' => $customer?->id,
            'created_by' => new UserRefResource($this->creator),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'last_visit_at' => $time($this->last_visit_at),
            'next_action' => $this->next_action,
            'my_last_visit_at' => $time($this->my_last_visit_at),
            'visits_count' => (int) $this->visits_count,
            // Monitoring's flags have no table yet (BE-39).
            'flag_id' => null,
            'customer' => $customer === null ? null : [
                'id' => $customer->id,
                'name' => $customer->name,
                'agent' => ['id' => $customer->agent->id, 'name' => $customer->agent->name, 'governorates' => UserResource::governorates($customer->agent)],
            ],
            // On one point only.
            'reps' => $this->when(array_key_exists('reps_summary', $attributes), fn (): array => array_map(
                fn (array $row): array => [
                    'rep' => new UserRefResource($row['rep']),
                    'visits_count' => $row['visits_count'],
                    'last_visit_at' => $row['last_visit_at']->toIso8601ZuluString(),
                ],
                $attributes['reps_summary'],
            )),
            'disabled_reason' => $this->disabled_reason,
            'disabled_note' => $this->disabled_note,
        ];
    }
}
