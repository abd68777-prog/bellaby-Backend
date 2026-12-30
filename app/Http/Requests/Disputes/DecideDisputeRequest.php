<?php

namespace App\Http\Requests\Disputes;

use App\Enums\DisputeDecisionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideDisputeRequest extends FormRequest
{
    /**
     * An approved recommendation has its own text.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $other = DisputeDecisionType::OtherSolution->value;

        return [
            'type' => ['required', Rule::enum(DisputeDecisionType::class)],
            'text' => ['nullable', "required_if:type,{$other}", "prohibited_unless:type,{$other}", 'string', 'max:5000'],
            'reason' => ['nullable', "required_if:type,{$other}", 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => __('validation.attributes.dispute_decision')];
    }
}
