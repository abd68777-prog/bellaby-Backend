<?php

namespace App\Http\Requests\Investigations;

use App\Enums\Classification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitForDecisionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'classification' => ['required', Rule::enum(Classification::class)],
            'proposed_action' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['classification' => __('validation.attributes.investigation_classification')];
    }
}
