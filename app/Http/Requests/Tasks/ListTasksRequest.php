<?php

namespace App\Http\Requests\Tasks;

use App\Enums\TaskSource;
use App\Enums\TaskStatus;
use App\Http\Requests\ListRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * The user's own to do unless asked otherwise. All of them only for who sees
 * every task.
 */
class ListTasksRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->query('scope') !== 'all' || Task::mayBeSeenWholeBy($this->actor());
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $viewer = $this->actor();

        match ($this->validated('scope') ?? 'assigned_to_me') {
            'all' => $query,
            'assigned_by_me' => $query->where('tasks.assigned_by', $viewer->id),
            default => $query->where('tasks.assignee_id', $viewer->id),
        };

        $query
            ->where($filters->only(['status', 'source', 'department_request_id', 'assignee_id']))
            ->when($filters->has('overdue'), fn (Builder $query) => $filters['overdue']
                ? $query->overdue()
                : $query->where(fn (Builder $either) => $either->whereNotIn('tasks.status', Task::WITH_ASSIGNEE)->orWhere('tasks.due_at', '>=', now())));

        return $this->applyPeriod($this->applySearch($query, ['tasks.title']), 'tasks.'.($this->validated('date_field') ?? 'due_at'));
    }

    protected function sorts(): array
    {
        return ['due_at' => 'due_at', 'created_at' => 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'due_at';
    }

    protected function booleanFilters(): array
    {
        return ['overdue'];
    }

    protected function filters(): array
    {
        return [
            'scope' => [Rule::in(['assigned_to_me', 'assigned_by_me', 'all'])],
            'status' => [Rule::enum(TaskStatus::class)],
            'overdue' => ['boolean'],
            'source' => [Rule::enum(TaskSource::class)],
            'department_request_id' => ['integer'],
            'date_field' => [Rule::in(['due_at', 'created_at'])],
            'assignee_id' => ['integer'],
        ];
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user();
    }
}
