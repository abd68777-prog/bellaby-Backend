<?php

namespace App\Http\Requests\Settings;

use App\Enums\ErrorCode;
use App\Enums\Kpi;
use App\Enums\SystemRole;
use App\Http\Requests\Concerns\ReportsBusinessErrors;
use App\Http\Requests\Concerns\TakesEffectiveMonth;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Takes each of the role's indicators once, a weight of 0 included: what a role
 * is rated by is not the client's to change.
 */
class UpdateKpiWeightsRequest extends FormRequest
{
    use ReportsBusinessErrors, TakesEffectiveMonth;

    private const int TOTAL = 100;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $role = $this->role();
        $keys = $role === null ? [] : array_column(Kpi::of($role), 'value');

        return [
            'role_key' => ['required', Rule::enum(SystemRole::class)->only(SystemRole::rated())],
            'effective_month' => $this->effectiveMonthRules(),
            'weights' => ['required', 'array', 'list', Rule::when($keys !== [], 'size:'.count($keys))],
            'weights.*' => ['array'],
            'weights.*.kpi_key' => ['required', 'string', 'distinct', Rule::when($keys !== [], [Rule::in($keys)])],
            'weights.*.weight' => ['required', 'integer:strict', 'between:0,'.self::TOTAL],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'effective_month.after_or_equal' => __('validation.custom.effective_month.begun'),
            'weights.size' => __('validation.custom.weights.all'),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && array_sum($this->weights()) !== self::TOTAL) {
                $this->break($validator, 'weights', ErrorCode::WeightsMustTotal100);
            }
        }];
    }

    public function role(): ?SystemRole
    {
        $role = $this->input('role_key');

        return is_string($role) ? SystemRole::tryFrom($role) : null;
    }

    /**
     * @return array<string, int> By the indicator's key.
     */
    public function weights(): array
    {
        return array_column($this->input('weights'), 'weight', 'kpi_key');
    }

    protected function businessCodes(): array
    {
        return [ErrorCode::WeightsMustTotal100];
    }
}
