<?php

namespace App\Http\Requests\Leaves;

use App\Enums\LeaveStatus;
use App\Http\Requests\ListRequest;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * `mine` unless asked otherwise. All of them only for who may read all.
 */
class ListLeavesRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->query('scope') !== 'all' || $this->actor()->checkPermissionTo('leaves.view_all');
    }

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    /**
     * @param  Builder<Leave>  $query
     * @return Builder<Leave>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $viewer = $this->actor();
        $term = $this->validated('q');
        $from = $this->validated('from');
        $to = $this->validated('to');

        match ($this->validated('scope') ?? 'mine') {
            'to_decide' => $query->decidableBy($viewer)->where('status', LeaveStatus::Pending)->where('user_id', '!=', $viewer->id),
            'all' => $query,
            default => $query->where('user_id', $viewer->id),
        };

        return $query
            ->when($filters->has('status'), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters->has('user_id'), fn (Builder $query) => $query->where('user_id', $filters['user_id']))
            ->when($term !== null, fn (Builder $query) => $query->whereRelation('employee', 'name', 'like', '%'.addcslashes((string) $term, '%_\\').'%'))
            // Those with any day in the period.
            ->when($from !== null, fn (Builder $query) => $query->where('to_date', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('from_date', '<=', $to));
    }

    protected function sorts(): array
    {
        return ['created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filters(): array
    {
        return [
            'scope' => [Rule::in(['mine', 'to_decide', 'all'])],
            'status' => [Rule::enum(LeaveStatus::class)],
            'user_id' => ['integer'],
        ];
    }
}
