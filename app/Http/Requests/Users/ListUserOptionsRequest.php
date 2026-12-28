<?php

namespace App\Http\Requests\Users;

use App\Enums\Department;
use App\Enums\UserPickerPurpose;
use App\Enums\UserType;
use App\Http\Requests\ListRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * A picker takes the whole list at once, by name.
 */
class ListUserOptionsRequest extends ListRequest
{
    public function purpose(): ?UserPickerPurpose
    {
        return $this->enum('purpose', UserPickerPurpose::class);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applySearch($query, ['name', 'email', 'phone'])
            ->when($filters->has('role_key'), fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', $filters['role_key'])))
            ->unless($this->boolean('include_inactive'), fn (Builder $query) => $query->whereNull('deactivated_at'))
            ->where($filters->only(['department', 'type']));
    }

    protected function sorts(): array
    {
        return [];
    }

    protected function defaultSort(): string
    {
        return '';
    }

    protected function listFilters(): array
    {
        return ['role_key'];
    }

    protected function booleanFilters(): array
    {
        return ['include_inactive'];
    }

    protected function filters(): array
    {
        return [
            'role_key' => ['array'],
            'role_key.*' => ['string', 'max:60'],
            'department' => [Rule::enum(Department::class)],
            'type' => [Rule::enum(UserType::class)],
            'purpose' => [Rule::enum(UserPickerPurpose::class)],
            'include_inactive' => ['boolean'],
        ];
    }
}
