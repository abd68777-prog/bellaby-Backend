<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ErrorCode;
use App\Enums\ItemType;
use App\Exceptions\ApiException;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\PricePeriod;
use App\Models\User;
use App\Support\BusinessCalendar;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds and cancels sale prices and unit costs.
 */
final readonly class SavePricePeriod
{
    public function __construct(private BusinessCalendar $calendar) {}

    /**
     * @throws ApiException When the item is inactive or not a product, or the day has passed.
     */
    public function price(User $user, Item $item, string $amount, string $startsOn): PricePeriod
    {
        return DB::transaction(function () use ($user, $item, $amount, $startsOn): PricePeriod {
            $item = Item::query()->lockForUpdate()->findOrFail($item->id);

            if (! $item->is_active) {
                throw new ApiException(ErrorCode::ItemInactive);
            }

            if ($item->type !== ItemType::Product) {
                throw new ApiException(ErrorCode::WrongItemType);
            }

            return $this->add($user, $item, $amount, $startsOn);
        });
    }

    /**
     * @throws ApiException When the item is a product, or the day has passed.
     */
    public function unitCost(User $user, Item $item, string $amount, string $startsOn): PricePeriod
    {
        return DB::transaction(function () use ($user, $item, $amount, $startsOn): PricePeriod {
            $item = Item::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->type === ItemType::Product) {
                throw new ApiException(ErrorCode::WrongItemType);
            }

            return $this->add($user, $item, $amount, $startsOn);
        });
    }

    /**
     * The first amount of a new item: a price or a unit cost, by its type.
     */
    public function initial(User $user, Item $item, string $amount): void
    {
        $this->add($user, $item, $amount, $this->calendar->today());
    }

    /**
     * Cancels a price that has not started. To change one, cancel and add.
     *
     * @throws ApiException When the price has started.
     */
    public function cancel(ItemPrice $price): void
    {
        DB::transaction(function () use ($price): void {
            $price = ItemPrice::query()->lockForUpdate()->findOrFail($price->id);

            if ($price->starts_on <= $this->calendar->today()) {
                throw new ApiException(ErrorCode::PriceAlreadyStarted);
            }

            $price->recordAudit(AuditAction::ItemPriceCancel, before: $price->auditSnapshot());
            $price->delete();
        });
    }

    private function add(User $user, Item $item, string $amount, string $startsOn): PricePeriod
    {
        if ($startsOn < $this->calendar->today()) {
            throw ApiException::forField(ErrorCode::PriceInPast, 'starts_on');
        }

        $isProduct = $item->type === ItemType::Product;
        $periods = $isProduct ? $item->prices() : $item->unitCosts();

        try {
            $period = $periods->create(['amount' => $amount, 'starts_on' => $startsOn, 'created_by' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            // The contract names no code for this.
            throw ValidationException::withMessages(['starts_on' => __('validation.unique', ['attribute' => __('validation.attributes.starts_on')])]);
        }

        $period->recordAudit($isProduct ? AuditAction::ItemPriceCreate : AuditAction::UnitCostCreate, after: $period->auditSnapshot());

        return $period;
    }
}
