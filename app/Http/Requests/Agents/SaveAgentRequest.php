<?php

namespace App\Http\Requests\Agents;

use App\Http\Requests\Auth\RequestOtpRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The contract's `AgentInput`, for a new file and for changes to one.
 */
class SaveAgentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        // A new file needs what its responses may not leave empty.
        $required = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];

        return [
            'name' => [...$required, 'string', 'max:100'],
            'contact_name' => [...$required, 'string', 'max:100'],
            'phone' => [...$required, 'string', 'regex:'.RequestOtpRequest::PHONE_PATTERN],
            'governorate_ids' => ['array'],
            'governorate_ids.*' => ['integer', 'distinct', 'exists:governorates,id'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
            'deactivation_reason' => ['nullable', 'string', 'max:1000'],
            'show_on_site' => ['boolean'],
            'site_phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
