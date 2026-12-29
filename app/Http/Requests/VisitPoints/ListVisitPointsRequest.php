<?php

namespace App\Http\Requests\VisitPoints;

use App\Enums\VisitPointReviewState;
use App\Enums\VisitPointStatus;
use App\Http\Requests\ListRequest;
use App\Models\VisitPoint;
use App\Support\ArabicName;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ListVisitPointsRequest extends ListRequest
{
    /**
     * A map shows every point of its frame at once, up to this many.
     */
    private const int ON_A_MAP = 2000;

    /**
     * @param  Builder<VisitPoint>  $query
     * @return Builder<VisitPoint>
     */
    public function applyFilters(Builder $query): Builder
    {
        $filters = $this->safe();
        $term = $this->validated('q');
        $like = fn (string $text): string => '%'.addcslashes($text, '%_\\').'%';
        // `not_customer` is another way to say `has_customer=false`.
        $hasCustomer = match (true) {
            $filters->has('has_customer') => $this->boolean('has_customer'),
            $filters->has('not_customer') => ! $this->boolean('not_customer'),
            default => null,
        };

        return $query
            ->when($term !== null, fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->where('name', 'like', $like($term))
                ->orWhere('phone', 'like', $like($term))
                ->orWhere('normalized_name', 'like', $like(ArabicName::normalize($term)))))
            ->where($filters->only(['type_id', 'specialty_id', 'governorate_id', 'status', 'review_state']))
            ->when($hasCustomer === true, fn (Builder $query) => $query->whereHas('customer'))
            ->when($hasCustomer === false, fn (Builder $query) => $query->whereDoesntHave('customer'))
            ->when($filters->has('bbox'), function (Builder $query) use ($filters): void {
                [$west, $south, $east, $north] = array_map(floatval(...), explode(',', (string) $filters['bbox']));

                $query->whereBetween('lng', [$west, $east])->whereBetween('lat', [$south, $north]);
            });
    }

    public function perPage(): int
    {
        return $this->validated('bbox') === null ? parent::perPage() : self::ON_A_MAP;
    }

    protected function sorts(): array
    {
        return ['name' => 'name'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function booleanFilters(): array
    {
        return ['has_customer', 'not_customer'];
    }

    protected function filters(): array
    {
        return [
            'type_id' => ['integer'],
            'specialty_id' => ['integer'],
            'governorate_id' => ['integer'],
            'status' => [Rule::enum(VisitPointStatus::class)],
            'review_state' => [Rule::enum(VisitPointReviewState::class)],
            'bbox' => ['string', $this->frame()],
            'has_customer' => ['boolean'],
            'not_customer' => ['boolean'],
        ];
    }

    /**
     * `minLng,minLat,maxLng,maxLat`.
     */
    private function frame(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $sides = explode(',', (string) $value);

            if (count($sides) !== 4 || array_filter($sides, is_numeric(...)) !== $sides
                || (float) $sides[0] > (float) $sides[2] || (float) $sides[1] > (float) $sides[3]) {
                $fail('validation.regex')->translate();
            }
        };
    }
}
