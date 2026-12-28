<?php

namespace App\Http\Requests\SampleRequests;

use App\Enums\SampleRequestStatus;
use App\Http\Requests\ListRequest;
use App\Models\SampleRequest;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListSampleRequestsRequest extends ListRequest
{
    /**
     * @param  Builder<SampleRequest>  $query
     * @return Builder<SampleRequest>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'created_at')
            ->where($filters->only(['status', 'rep_id']))
            ->when($filters->has('requested_by'), fn (Builder $query) => $query->where(
                'requested_by',
                $filters['requested_by'] === 'me' ? $this->user()?->getAuthIdentifier() : $filters['requested_by'],
            ));
    }

    protected function sorts(): array
    {
        return [
            'status_new_first' => fn (Builder $query) => $query
                ->orderByRaw('status = ? DESC', [SampleRequestStatus::New->value])
                ->orderByDesc('created_at'),
            'created_at' => 'created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'status_new_first';
    }

    protected function filters(): array
    {
        return [
            'status' => [Rule::enum(SampleRequestStatus::class)],
            'rep_id' => ['integer'],
            'requested_by' => ['string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== 'me' && ! ctype_digit($value)) {
                    $fail(__('validation.integer', ['attribute' => $attribute]));
                }
            }],
        ];
    }
}
