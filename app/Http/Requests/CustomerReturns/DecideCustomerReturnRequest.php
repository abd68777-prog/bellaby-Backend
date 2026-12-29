<?php

namespace App\Http\Requests\CustomerReturns;

use App\Enums\Responsibility;
use App\Enums\ReturnStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Damaged needs who is responsible, rejected needs why.
 */
class DecideCustomerReturnRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ReturnStatus::Restocked->value, ReturnStatus::Damaged->value, ReturnStatus::Rejected->value])],
            'responsibility' => ['required_if:decision,'.ReturnStatus::Damaged->value, 'nullable', Rule::enum(Responsibility::class)],
            'reason' => ['required_if:decision,'.ReturnStatus::Rejected->value, 'nullable', 'string', 'max:1000'],
        ];
    }
}
