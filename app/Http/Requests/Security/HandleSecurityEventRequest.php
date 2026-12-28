<?php

namespace App\Http\Requests\Security;

use App\Enums\SecurityEventAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandleSecurityEventRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(SecurityEventAction::class)],
            'note' => ['required', 'string', 'max:1000'],
        ];
    }

    public function action(): SecurityEventAction
    {
        return SecurityEventAction::from($this->validated('action'));
    }
}
