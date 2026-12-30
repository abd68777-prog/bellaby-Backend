<?php

namespace App\Http\Requests\Plans;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Refusing needs why.
 */
class DecidePlanRevisionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['APPROVED', 'REJECTED'])],
            'reason' => ['required_if:decision,REJECTED', 'nullable', 'string', 'max:1000'],
        ];
    }
}
