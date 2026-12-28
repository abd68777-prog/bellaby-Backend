<?php

namespace App\Http\Requests\Batches;

use App\Http\Requests\ListRequest;

class ListRecallsRequest extends ListRequest
{
    protected function sorts(): array
    {
        return ['occurred_at' => 'occurred_at'];
    }

    protected function defaultSort(): string
    {
        return '-occurred_at';
    }

    protected function filters(): array
    {
        return ['batch_id' => ['integer']];
    }
}
