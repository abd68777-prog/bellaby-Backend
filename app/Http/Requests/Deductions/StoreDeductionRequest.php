<?php

namespace App\Http\Requests\Deductions;

use App\Enums\DeductionSource;
use App\Http\Requests\Items\StorePricePeriodRequest;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeductionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // An agent's account is not an employee's.
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')->whereNull('agent_id')],
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN, 'not_regex:/^0+\.00$/'],
            // An investigation deducts by its own decision.
            'source' => ['required', Rule::enum(DeductionSource::class)->except(DeductionSource::Investigation)],
            'reason' => ['required', 'string', 'max:1000'],
            // There are no tasks to name yet.
            'task_id' => ['nullable', 'integer', Rule::in([])],
        ];
    }
}
