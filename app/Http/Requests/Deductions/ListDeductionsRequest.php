<?php

namespace App\Http\Requests\Deductions;

use App\Enums\DeductionKind;
use App\Enums\DeductionSource;
use App\Http\Requests\ListRequest;
use App\Models\Deduction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListDeductionsRequest extends ListRequest
{
    /**
     * @param  Builder<Deduction>  $query
     * @return Builder<Deduction>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        // Joined for the search by name.
        $query->join('users', 'users.id', '=', 'deductions.user_id')->select('deductions.*');

        return $this->applySearch($query, ['deductions.reason', 'users.name'])
            ->when($filters->has('user_id'), fn (Builder $query) => $query->where('deductions.user_id', $filters['user_id']))
            ->when($filters->has('month'), fn (Builder $query) => $query->where('deductions.month', $filters['month']))
            ->when($filters->has('source'), fn (Builder $query) => $query->whereIn('deductions.source', $filters['source']))
            ->when($filters->has('kind'), fn (Builder $query) => $filters['kind'] === DeductionKind::Reversal->value
                ? $query->whereNotNull('deductions.reverses_id')
                : $query->whereNull('deductions.reverses_id'));
    }

    protected function sorts(): array
    {
        return ['created_at' => 'deductions.created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function listFilters(): array
    {
        return ['source'];
    }

    protected function filters(): array
    {
        return [
            'user_id' => ['integer'],
            'month' => ['date_format:Y-m'],
            'source' => ['array'],
            'source.*' => [Rule::enum(DeductionSource::class)],
            'kind' => [Rule::enum(DeductionKind::class)],
        ];
    }
}
