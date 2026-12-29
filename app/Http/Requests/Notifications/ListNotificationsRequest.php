<?php

namespace App\Http\Requests\Notifications;

use App\Http\Requests\ListRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

class ListNotificationsRequest extends ListRequest
{
    /**
     * @param  Builder<DatabaseNotification>  $query
     * @return Builder<DatabaseNotification>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $query->when($this->safe()->has('unread'), fn (Builder $query) => $this->boolean('unread')
            ? $query->whereNull('read_at')
            : $query->whereNotNull('read_at'));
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
        return ['unread'];
    }

    protected function filters(): array
    {
        return ['unread' => ['boolean']];
    }
}
