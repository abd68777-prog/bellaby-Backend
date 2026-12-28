<?php

namespace App\Http\Requests\Delegations;

use App\Http\Requests\ListRequest;

class ListDelegationsRequest extends ListRequest
{
    protected function sorts(): array
    {
        return ['from' => 'starts_on'];
    }

    protected function defaultSort(): string
    {
        return '-from';
    }
}
