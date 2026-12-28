<?php

namespace App\Auth;

use App\Enums\SystemRole;
use App\Enums\UserPickerPurpose;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The employees that someone without `users.view` finds in pickers: the ones
 * their own work is about.
 */
final readonly class PickableUsers
{
    /**
     * @return Builder<User>
     */
    public function for(User $viewer, ?UserPickerPurpose $purpose): Builder
    {
        $query = User::query();

        // The executive, IT and monitoring work with everyone.
        if (! $viewer->canAny(['users.view', 'flags.view'])) {
            $query->where(fn (Builder $scope) => $this->limitToOwn($scope, $viewer));
        }

        match ($purpose) {
            UserPickerPurpose::AssignCount => $this->whereRole($query, SystemRole::WarehouseWorker),
            UserPickerPurpose::Delegate => $query->where('is_department_head', true)->whereNull('deactivated_at'),
            UserPickerPurpose::Manager => $query->where('type', UserType::Web)->whereNull('agent_id'),
            UserPickerPurpose::DepartmentMember => $query->whereNotNull('department')->where('department', $viewer->department),
            UserPickerPurpose::RepFilter => $query->where('type', UserType::Rep),
            UserPickerPurpose::FlagSubject, UserPickerPurpose::InvestigationSubject, null => null,
        };

        return $query;
    }

    /**
     * @param  Builder<User>  $query
     */
    private function limitToOwn(Builder $query, User $viewer): void
    {
        $query->where('manager_id', $viewer->id);

        // A department's report names its members, whoever writes it.
        if ($viewer->department !== null && ($viewer->is_department_head || $viewer->checkPermissionTo('periodic_reports.create'))) {
            $query->orWhere('department', $viewer->department);
        }

        if ($viewer->checkPermissionTo('reps.view')) {
            $query->orWhere(fn (Builder $reps) => $reps->visibleTo($viewer));
        }

        if ($viewer->checkPermissionTo('stock_counts.create')) {
            $query->orWhere(fn (Builder $workers) => $this->whereRole($workers, SystemRole::WarehouseWorker));
        }
    }

    /**
     * @param  Builder<User>  $query
     */
    private function whereRole(Builder $query, SystemRole $role): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $role));
    }
}
