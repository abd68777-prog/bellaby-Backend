<?php

namespace App\Http\Requests\Tasks;

use App\Enums\TaskResolutionAction;
use App\Http\Requests\Items\StorePricePeriodRequest;
use App\Models\Deduction;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Deducting takes the permission to deduct too, which no delegation passes on:
 * a delegate may only close.
 */
class ResolveTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $action = is_string($this->input('action')) ? TaskResolutionAction::tryFrom($this->input('action')) : null;

        return $action?->deducts() !== true || $user->checkPermissionTo(Deduction::CREATE);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(TaskResolutionAction::class)],
            'reason' => ['required', 'string', 'max:1000'],
            'deduction_amount' => [
                'required_if:action,DEDUCT,DEDUCT_AND_CLOSE', 'prohibited_if:action,CLOSE', 'nullable', 'string',
                'regex:'.StorePricePeriodRequest::AMOUNT_PATTERN, 'not_regex:/^0+\.00$/',
            ],
        ];
    }
}
