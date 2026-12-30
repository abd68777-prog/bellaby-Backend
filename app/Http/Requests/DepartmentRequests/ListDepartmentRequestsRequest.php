<?php

namespace App\Http\Requests\DepartmentRequests;

use App\Enums\Department;
use App\Enums\DeptRequestStatus;
use App\Http\Requests\ListRequest;
use App\Models\DepartmentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Without a direction, all that the user sees.
 */
class ListDepartmentRequestsRequest extends ListRequest
{
    /**
     * @param  Builder<DepartmentRequest>  $query
     * @return Builder<DepartmentRequest>
     */
    public function applyFilters(Builder $query): Builder
    {
        /** @var User $viewer */
        $viewer = $this->user();
        $filters = $this->safe();
        $other = $this->validated('department');

        match ($this->validated('direction')) {
            'incoming' => $query->where('to_department', $viewer->department)->when($other, fn (Builder $query) => $query->where('from_department', $other)),
            'outgoing' => $query->where('from_department', $viewer->department)->when($other, fn (Builder $query) => $query->where('to_department', $other)),
            default => $query->when($other, fn (Builder $query) => $query->where(fn (Builder $either) => $either
                ->where('from_department', $other)
                ->orWhere('to_department', $other))),
        };

        $query
            ->visibleTo($viewer)
            ->where($filters->only(['status']))
            ->when($filters->has('overdue'), fn (Builder $query) => $filters['overdue'] ? $query->overdue() : $query->notOverdue());

        return $this->applySearch($query, ['description']);
    }

    protected function sorts(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function booleanFilters(): array
    {
        return ['overdue'];
    }

    protected function filters(): array
    {
        return [
            'direction' => [Rule::in(['incoming', 'outgoing'])],
            'status' => [Rule::enum(DeptRequestStatus::class)],
            'overdue' => ['boolean'],
            'department' => [Rule::enum(Department::class)],
        ];
    }
}
