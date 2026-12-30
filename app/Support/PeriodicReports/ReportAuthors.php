<?php

namespace App\Support\PeriodicReports;

use App\Enums\Department;
use App\Enums\SystemRole;
use App\Models\PeriodicReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who writes periodic reports, and about whom: the head of a department about
 * all of it, and a supervisor about those who report to them.
 */
final readonly class ReportAuthors
{
    /**
     * What a report of the user's would be of. Null for someone who writes none.
     *
     * @return ?array{department: Department, supervisor_id: ?int}
     */
    public function ownershipOf(User $user): ?array
    {
        if ($user->department === null || ! $user->checkPermissionTo(PeriodicReport::WRITE)) {
            return null;
        }

        return match (true) {
            $user->is_department_head => ['department' => $user->department, 'supervisor_id' => null],
            $user->hasRole(SystemRole::Supervisor) => ['department' => $user->department, 'supervisor_id' => $user->id],
            default => null,
        };
    }

    /**
     * Null while the department has none who may write.
     */
    public function headOf(Department $department): ?User
    {
        return $this->writers()->where('department', $department)->where('is_department_head', true)->orderBy('id')->first();
    }

    /**
     * Who answers for a report now: its author may have left the place.
     */
    public function currentOf(PeriodicReport $report): ?User
    {
        return $report->supervisor_id === null
            ? $this->headOf($report->department)
            : $this->writers()->find($report->supervisor_id);
    }

    /**
     * @return Builder<User>
     */
    public function supervisors(): Builder
    {
        return $this->writers()
            ->whereNotNull('department')
            ->where('is_department_head', false)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', SystemRole::Supervisor));
    }

    /**
     * Those the report is about, whose work it answers for.
     *
     * @return Builder<User>
     */
    public function members(PeriodicReport $report): Builder
    {
        return User::query()->whereNull('agent_id')->where(fn (Builder $members) => $report->supervisor_id === null
            ? $members->where('department', $report->department)
            : $members->whereKey($report->supervisor_id)->orWhere('manager_id', $report->supervisor_id));
    }

    /**
     * Those who report to the author, whom they rate.
     *
     * @return Builder<User>
     */
    public function team(PeriodicReport $report): Builder
    {
        return User::query()->whereNull('agent_id')->whereNull('deactivated_at')->where('manager_id', $report->author_id);
    }

    /**
     * @return Builder<User>
     */
    private function writers(): Builder
    {
        return User::permission(PeriodicReport::WRITE)->whereNull('deactivated_at');
    }
}
