<?php

namespace App\Http\Requests\Security;

use App\Enums\SecurityEventKind;
use App\Http\Requests\ListRequest;
use App\Models\SecurityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListSecurityEventsRequest extends ListRequest
{
    /**
     * @param  Builder<SecurityEvent>  $query
     * @return Builder<SecurityEvent>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $query
            ->when($filters->has('handled'), fn (Builder $query) => $query->whereNull('handled_at', not: $this->boolean('handled')))
            ->where($filters->only(['kind']));
    }

    protected function sorts(): array
    {
        return ['occurred_at' => 'occurred_at'];
    }

    protected function defaultSort(): string
    {
        return '-occurred_at';
    }

    protected function booleanFilters(): array
    {
        return ['handled'];
    }

    protected function filters(): array
    {
        return [
            'handled' => ['boolean'],
            'kind' => [Rule::enum(SecurityEventKind::class)],
        ];
    }
}
