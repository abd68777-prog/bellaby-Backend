<?php

namespace App\Http\Requests\Flags;

use App\Enums\FlagStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideFlagRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::enum(FlagStatus::class)->only([FlagStatus::Cleared, FlagStatus::Confirmed, FlagStatus::Escalated])],
            'note' => ['required_if:decision,'.FlagStatus::Confirmed->value, 'nullable', 'string', 'max:1000'],
            'investigation_title' => ['required_if:decision,'.FlagStatus::Escalated->value, 'nullable', 'string', 'max:200'],
        ];
    }
}
