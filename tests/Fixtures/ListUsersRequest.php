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
            'unverified_first' => fn (Builder $query) => $query->orderByRaw('email_verified_at is null desc'),
        ];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }
}
