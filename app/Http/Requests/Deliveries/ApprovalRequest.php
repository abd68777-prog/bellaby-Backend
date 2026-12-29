<?php

namespace App\Http\Requests\Deliveries;

use App\Enums\DeliveryRequestType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApprovalRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(DeliveryRequestType::class)],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
