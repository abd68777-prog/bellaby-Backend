<?php

namespace App\Http\Requests\AgentReturns;

use App\Enums\LocationType;
use App\Models\Location;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Approving names the warehouse, which may be left out when there is only one;
 * refusing needs why.
 */
class DecideAgentReturnRequest extends FormRequest
{
    private ?int $toLocationId = null;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['APPROVED', 'REJECTED'])],
            'to_location_id' => ['nullable', 'integer'],
            'reason' => ['required_if:decision,REJECTED', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [$this->check(...)];
    }

    /**
     * The validated input, with the warehouse that an approval goes to.
     *
     * @return array{decision: string, to_location_id: ?int, reason?: ?string}
     */
    public function decision(): array
    {
        /** @var array{decision: string, reason?: ?string} $data */
        $data = $this->validated();

        return [...$data, 'to_location_id' => $this->toLocationId];
    }

    private function check(Validator $validator): void
    {
        if ($this->input('decision') !== 'APPROVED' || $validator->errors()->has('to_location_id')) {
            return;
        }

        $warehouses = Location::query()->where(['type' => LocationType::Warehouse, 'is_active' => true])->pluck('id');
        $chosen = $this->filled('to_location_id') ? $this->integer('to_location_id') : ($warehouses->count() === 1 ? (int) $warehouses->first() : null);

        if ($chosen === null) {
            $validator->errors()->add('to_location_id', __('validation.required', ['attribute' => __('validation.attributes.to_location_id')]));
        } elseif (! $warehouses->contains($chosen)) {
            $validator->errors()->add('to_location_id', __('validation.exists', ['attribute' => __('validation.attributes.to_location_id')]));
        } else {
            $this->toLocationId = $chosen;
        }
    }
}
