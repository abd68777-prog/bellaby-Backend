<?php

namespace App\Http\Requests\AgentReturns;

use App\Enums\AgentReturnStatus;
use App\Http\Requests\ListRequest;
use App\Models\AgentReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListAgentReturnsRequest extends ListRequest
{
    /**
     * @param  Builder<AgentReturn>  $query
     * @return Builder<AgentReturn>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'created_at')
            ->when($filters->has('agent_id'), fn (Builder $query) => $query->where('agent_id', $filters['agent_id']))
            ->when($filters->has('status'), fn (Builder $query) => $query->whereIn('status', $filters['status']));
    }

    /**
     * Those waiting for a decision first, then the newest.
     */
    protected function sorts(): array
    {
        return [
            'pending_first' => fn (Builder $query) => $query
                ->orderByRaw('status = ? DESC', [AgentReturnStatus::Pending->value])
                ->orderByDesc('created_at'),
            'created_at' => 'created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'pending_first';
    }

    protected function listFilters(): array
    {
        return ['status'];
    }

    protected function filters(): array
    {
        return [
            'agent_id' => ['integer'],
            'status' => ['array'],
            'status.*' => [Rule::enum(AgentReturnStatus::class)],
        ];
    }
}
