<?php

namespace App\Http\Requests\Visits;

use App\Enums\VisitVerification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideVisitRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([VisitVerification::Confirmed->value, VisitVerification::Rejected->value])],
            'reason' => ['required_if:decision,'.VisitVerification::Rejected->value, 'nullable', 'string', 'max:1000'],
        ];
    }
}
