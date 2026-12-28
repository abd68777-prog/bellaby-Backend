<?php

namespace App\Http\Requests\WithdrawRequests;

use App\Enums\WithdrawStatus;
use App\Http\Requests\ListRequest;
use App\Models\WithdrawRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListWithdrawRequestsRequest extends ListRequest
{
    /**
     * @param  Builder<WithdrawRequest>  $query
     * @return Builder<WithdrawRequest>
     */
    public function applyFilters(Builder $query): Builder
    {
        return $this->applyPeriod($query, 'created_at')->where($this->safe()->only(['status', 'rep_id']));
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
        return ['status' => [Rule::enum(WithdrawStatus::class)], 'rep_id' => ['integer']];
    }
}
