<?php

namespace App\Http\Requests\Users;

use App\Enums\Department;
use App\Enums\UserType;
use App\Http\Requests\ListRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListUsersRequest extends ListRequest
{
    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applySearch($query, ['name', 'email', 'phone'])
            ->when($filters->has('role_id'), fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereKey($filters['role_id'])))
            ->when($filters->has('role_key'), fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', $filters['role_key'])))
            ->when($filters->has('governorate_id'), fn (Builder $query) => $query->whereHas('governorates', fn (Builder $governorates) => $governorates->whereKey($filters['governorate_id'])))
            ->when($filters->has('is_active'), fn (Builder $query) => $query->whereNull('deactivated_at', not: ! $this->boolean('is_active')))
            ->where($filters->only(['department', 'agent_id', 'type', 'manager_id']));
    }

    protected function sorts(): array
    {
        return ['name' => 'name'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function listFilters(): array
    {
        return ['role_key', 'include'];
    }

    protected function booleanFilters(): array
    {
        return ['is_active'];
    }

    protected function filters(): array
    {
        return [
            'role_id' => ['integer'],
            'role_key' => ['array'],
            'role_key.*' => ['string', 'max:60'],
            'department' => [Rule::enum(Department::class)],
            'agent_id' => ['integer'],
            'is_active' => ['boolean'],
            'type' => [Rule::enum(UserType::class)],
            'governorate_id' => ['integer'],
            'manager_id' => ['integer'],
            'include' => ['array'],
            'include.*' => [Rule::in(['today', 'location'])],
        ];
    }
}
