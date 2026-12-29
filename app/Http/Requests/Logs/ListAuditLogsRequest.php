<?php

namespace App\Http\Requests\Logs;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use App\Http\Requests\ListRequest;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListAuditLogsRequest extends ListRequest
{
    /**
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $this->applyPeriod($query, 'created_at')
            ->where($this->safe()->only(['user_id', 'entity_type', 'entity_id', 'action']));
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
            'user_id' => ['integer'],
            'entity_type' => [Rule::enum(AuditEntity::class)],
            'entity_id' => ['integer'],
            'action' => [Rule::enum(AuditAction::class)],
        ];
    }
}
