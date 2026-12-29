<?php

namespace App\Http\Requests\Visits;

use App\Enums\PhotoStatus;
use App\Enums\VisitVerification;
use App\Http\Requests\Concerns\FiltersByFrame;
use App\Http\Requests\ListRequest;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * The visits of the list and of the map, which take the same filters.
 */
class ListVisitsRequest extends ListRequest
{
    use FiltersByFrame;

    /**
     * The governorate is that of the point, and the frame holds where the visit
     * started.
     *
     * @param  Builder<Visit>  $query
     * @return Builder<Visit>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();

        return $this->applyPeriod($query, 'visits.started_at')
            ->where($filters->only(['rep_id', 'visit_point_id', 'photo_status']))
            ->when($filters->has('verification_status'), fn (Builder $query) => $query->whereIn('verification_status', $filters['verification_status']))
            ->when($filters->has('governorate_id'), fn (Builder $query) => $query->whereHas('visitPoint', fn (Builder $point) => $point->where('governorate_id', $filters['governorate_id'])))
            ->when($filters->has('customer_id'), fn (Builder $query) => $query->whereHas('visitPoint.customer', fn (Builder $customer) => $customer->whereKey($filters['customer_id'])))
            ->when($filters->has('bbox'), fn (Builder $query) => $this->withinFrame($query, (string) $filters['bbox'], 'start_lng', 'start_lat'));
    }

    protected function sorts(): array
    {
        return ['started_at' => 'started_at'];
    }

    protected function defaultSort(): string
    {
        return '-started_at';
    }

    protected function listFilters(): array
    {
        return ['verification_status'];
    }

    protected function filters(): array
    {
        return [
            'rep_id' => ['integer'],
            'visit_point_id' => ['integer'],
            'photo_status' => [Rule::enum(PhotoStatus::class)],
            'governorate_id' => ['integer'],
            'customer_id' => ['integer'],
            'verification_status' => ['array'],
            'verification_status.*' => [Rule::enum(VisitVerification::class)],
            'bbox' => ['string', $this->frame()],
        ];
    }
}
