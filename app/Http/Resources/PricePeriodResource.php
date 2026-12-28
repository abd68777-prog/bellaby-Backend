<?php

namespace App\Http\Resources;

use App\Models\PricePeriod;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection as BaseCollection;

/**
 * The contract's `PricePeriod`.
 *
 * @property PricePeriod $resource
 */
class PricePeriodResource extends JsonResource
{
    public function __construct(PricePeriod $period, private readonly ?string $endsOn = null)
    {
        parent::__construct($period);
    }

    /**
     * One period, ending where the item's next one starts.
     */
    public static function of(PricePeriod $period): self
    {
        $nextStart = $period::query()->where('item_id', $period->item_id)->where('starts_on', '>', $period->starts_on)->min('starts_on');

        return new self($period, self::dayBefore($nextStart));
    }

    /**
     * The periods of an item, the latest first. Each ends the day before the
     * next one starts.
     *
     * @param  Collection<int, covariant PricePeriod>  $periods  Ordered by `starts_on`, the latest first.
     * @return BaseCollection<int, self>
     */
    public static function history(Collection $periods): BaseCollection
    {
        $nextStart = null;

        return $periods->toBase()->map(function (PricePeriod $period) use (&$nextStart): self {
            $endsOn = self::dayBefore($nextStart);
            $nextStart = $period->starts_on;

            return new self($period, $endsOn);
        });
    }

    private static function dayBefore(?string $date): ?string
    {
        return $date === null ? null : CarbonImmutable::parse($date)->subDay()->format('Y-m-d');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'amount' => Money::of($this->resource->amount),
            'starts_on' => $this->resource->starts_on,
            'ends_on' => $this->endsOn,
            'created_by' => new UserRefResource($this->resource->creator),
        ];
    }
}
