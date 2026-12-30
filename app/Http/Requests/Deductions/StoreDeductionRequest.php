<?php

namespace App\Http\Requests\Deductions;

use App\Enums\DeductionSource;
use App\Http\Requests\Items\StorePricePeriodRequest;
use App\Models\Task;
use App\Models\User;
use Closure;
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
            'task_id' => ['nullable', 'prohibited_unless:source,TASK', 'integer', $this->overdueTaskOfTheEmployee(...)],
        ];
    }

    private function overdueTaskOfTheEmployee(string $attribute, mixed $value, Closure $fail): void
    {
        if (Task::query()->overdue()->whereKey($value)->where('assignee_id', $this->input('user_id'))->doesntExist()) {
            $fail('validation.exists')->translate();
        }
    }
}
