<?php

namespace App\Http\Requests\Website;

use App\Enums\SiteMessageStatus;
use App\Enums\SiteMessageType;
use App\Http\Requests\ListRequest;
use App\Models\SiteMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListSiteMessagesRequest extends ListRequest
{
    /**
     * @param  Builder<SiteMessage>  $query
     * @return Builder<SiteMessage>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applySearch($this->applyPeriod($query, 'created_at'), ['name', 'phone', 'message'])
            ->when($filters->has('type'), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters->has('status'), fn (Builder $query) => $query->where('status', $filters['status']));
    }

    /**
     * Those nobody handled first, then the newest.
     */
    protected function sorts(): array
    {
        return [
            'new_first' => fn (Builder $query) => $query
                ->orderByRaw('status = ? DESC', [SiteMessageStatus::New->value])
                ->orderByDesc('created_at'),
            'created_at' => 'created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'new_first';
    }

    protected function filters(): array
    {
        return [
            'type' => [Rule::enum(SiteMessageType::class)],
            'status' => [Rule::enum(SiteMessageStatus::class)],
        ];
    }
}
