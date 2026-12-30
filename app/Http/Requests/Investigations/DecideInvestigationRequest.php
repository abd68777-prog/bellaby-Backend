<?php

namespace App\Http\Requests\Investigations;

use App\Http\Requests\Items\StorePricePeriodRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideInvestigationRequest extends FormRequest
{
    /**
     * The employee reads the reason of the deduction, and not the decision.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        // Not `required_with`, to which an empty object is nothing.
        $withDeduction = Rule::requiredIf(is_array($this->input('deduction')));

        return [
            'text' => ['required', 'string', 'max:5000'],
            'deduction' => ['nullable', 'array'],
            'deduction.amount' => [$withDeduction, 'string', 'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN, 'not_regex:/^0+\.00$/'],
            'deduction.reason' => [$withDeduction, 'string', 'max:1000'],
        ];
    }
}
