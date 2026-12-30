<?php

namespace App\Http\Requests\Settings;

use App\Enums\SystemRole;
use App\Http\Requests\Concerns\TakesEffectiveMonth;
use App\Models\ComparisonGroupSet;
use App\Models\ComparisonGroupVersion;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A role is in one group at most, and so is a named employee. An employee may be
 * named in another group than their role's: the name wins.
 */
class UpdateComparisonGroupsRequest extends FormRequest
{
    use TakesEffectiveMonth;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'effective_month' => $this->effectiveMonthRules(),
            'groups' => ['required', 'array', 'list', 'max:50'],
            'groups.*' => ['array'],
            'groups.*.id' => ['nullable', 'integer:strict', 'distinct'],
            'groups.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'groups.*.role_keys' => ['array', 'list'],
            'groups.*.role_keys.*' => ['distinct', Rule::enum(SystemRole::class)->only(SystemRole::rated())],
            'groups.*.user_ids' => ['array', 'list'],
            'groups.*.user_ids.*' => ['integer:strict', 'distinct'],
            'groups.*.agent_coefficient' => ['numeric:strict', 'decimal:0,2', 'between:0.5,2'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $current = ComparisonGroupSet::knownFrom($this->input('effective_month'));
            $groupIds = $current->pluck('comparison_group_id')->all();
            $userIds = [...$this->newMembers(), ...$current->flatMap(fn (ComparisonGroupVersion $group): array => $group->users->modelKeys())];

            foreach ($this->input('groups') as $index => $group) {
                if (isset($group['id']) && ! in_array($group['id'], $groupIds, true)) {
                    $this->reject($validator, "groups.{$index}.id");
                }

                if (($group['role_keys'] ?? []) === [] && ($group['user_ids'] ?? []) === []) {
                    $validator->errors()->add("groups.{$index}.role_keys", __('validation.custom.groups.empty'));
                }

                foreach ($group['user_ids'] ?? [] as $position => $userId) {
                    if (! in_array($userId, $userIds, true)) {
                        $this->reject($validator, "groups.{$index}.user_ids.{$position}");
                    }
                }
            }
        }];
    }

    /**
     * Which of the users sent could join a group today: active, and with a role
     * that has a score. Whoever is in one already may stay, or an account's
     * deactivation would block every later save.
     *
     * @return list<int>
     */
    private function newMembers(): array
    {
        return array_values(User::query()
            ->whereKey(array_merge(...array_map(fn (array $group): array => $group['user_ids'] ?? [], $this->input('groups'))))
            ->whereNull('deactivated_at')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', array_column(SystemRole::rated(), 'value')))
            ->pluck('id')
            ->all());
    }

    private function reject(Validator $validator, string $field): void
    {
        $validator->errors()->add($field, __('validation.exists', ['attribute' => $validator->getDisplayableAttribute($field)]));
    }
}
