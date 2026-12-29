<?php

namespace App\Http\Requests\Deliveries;

use App\Enums\DeliveryDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideDeliveryRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(DeliveryDecision::class)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
