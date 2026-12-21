<?php

namespace Tests\Fixtures;

use App\Http\Requests\ListRequest;
use Illuminate\Database\Eloquent\Builder;

class ListUsersRequest extends ListRequest
{
    protected function sorts(): array
    {
        return [
            'name' => 'name',
            'created_at' => 'created_at',
            'deactivated_first' => fn (Builder $query) => $query->orderByRaw('deactivated_at is not null desc'),
        ];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }
}
