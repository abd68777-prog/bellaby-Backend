<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class SaveItem
{
    public function __construct(private SavePricePeriod $savePricePeriod) {}

    /**
     * Adds an item, active, with its first price or unit cost from today.
     *
     * @param  array<string, mixed>  $attributes  The item's columns.
     */
    public function create(User $user, array $attributes, ?string $initialAmount): Item
    {
        return DB::transaction(function () use ($user, $attributes, $initialAmount): Item {
            $item = Item::query()->create(Arr::except($attributes, ['is_active', 'deactivation_reason']));
            $item->recordAudit(AuditAction::ItemCreate, after: $item->auditSnapshot());

            if ($initialAmount !== null) {
                $this->savePricePeriod->initial($user, $item, $initialAmount);
            }

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes  The columns that change.
     */
    public function update(Item $item, array $attributes): Item
    {
        return DB::transaction(function () use ($item, $attributes): Item {
            $item = Item::query()->lockForUpdate()->findOrFail($item->id);
            $isActive = $attributes['is_active'] ?? $item->is_active;

            // The time is the first deactivation's. A reason sent with
            // `is_active = false` replaces the stored one; otherwise it stays.
            if ($isActive) {
                $attributes = [...$attributes, 'deactivation_reason' => null, 'deactivated_at' => null];
            } elseif ($item->is_active) {
                $attributes['deactivated_at'] = now();
            } elseif (! isset($attributes['is_active'], $attributes['deactivation_reason'])) {
                unset($attributes['deactivation_reason']);
            }

            if ((clone $item)->fill($attributes)->isDirty()) {
                $item->audited(AuditAction::ItemUpdate, fn () => $item->update($attributes));
            }

            return $item;
        });
    }
}
