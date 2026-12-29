<?php

namespace App\Http\Requests\Logs;

use App\Enums\ConfidentialEntity;
use App\Http\Requests\ListRequest;
use App\Models\AccessLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListAccessLogsRequest extends ListRequest
{
    /**
     * @param  Builder<AccessLog>  $query
     * @return Builder<AccessLog>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $this->applyPeriod($query, 'viewed_at')
            ->where($this->safe()->only(['user_id', 'entity_type', 'entity_id']));
    }

    protected function sorts(): array
    {
        return ['viewed_at' => 'viewed_at'];
    }

    protected function defaultSort(): string
    {
        return '-viewed_at';
    }

    protected function filters(): array
    {
        return [
            'user_id' => ['integer'],
            'entity_type' => [Rule::enum(ConfidentialEntity::class)],
            'entity_id' => ['integer'],
        ];
    }
}
