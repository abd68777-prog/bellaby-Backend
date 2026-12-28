<?php

namespace App\Http\Requests\Stock;

use App\Http\Requests\ListRequest;

class ListDiscrepanciesRequest extends ListRequest
{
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
        return ['location_id' => ['integer']];
    }
}
