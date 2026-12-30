<?php

namespace App\Http\Requests\Plans;

use App\Enums\Department;
use App\Models\MonthlyPlan;
use App\Models\User;
use App\Support\Plans\PlanTargetRules;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;

class RevisePlanRequest extends FormRequest
{
    public function authorize(#[CurrentUser] User $user): bool
    {
        return MonthlyPlan::mayRevise($user, $this->department());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...PlanTargetRules::for($this->department(), $this->input('targets')),
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * In the order they were sent. The validator puts those that have the field
     * of its first rule before the rest.
     *
     * @return array<int, array<string, mixed>>
     */
    public function targets(): array
    {
        $targets = $this->validated('targets');
        ksort($targets);

        return $targets;
    }

    private function department(): Department
    {
        /** @var Department $department The route takes no other. */
        $department = $this->route('department');

        return $department;
    }
}
