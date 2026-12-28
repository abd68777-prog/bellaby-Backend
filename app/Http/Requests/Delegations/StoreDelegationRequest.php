<?php

namespace App\Http\Requests\Delegations;

use App\Enums\UserType;
use App\Models\User;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDelegationRequest extends FormRequest
{
    /**
     * The delegate is one of the `purpose=delegate` picker's: an active
     * department head.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(BusinessCalendar $calendar): array
    {
        return [
            'delegate_id' => [
                'required',
                'integer',
                Rule::notIn([$this->user()?->getAuthIdentifier()]),
                Rule::exists(User::class, 'id')->where('type', UserType::Web->value)->where('is_department_head', true)->whereNull('deactivated_at'),
            ],
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$calendar->today()],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
