<?php

namespace App\Alerts;

use App\Enums\NotificationType;
use App\Models\User;
use App\Support\Stock\LowStock;

/**
 * Items the warehouses have less of than their minimum, told to logistics each
 * time one falls below it.
 */
final readonly class LowStockAlert implements ScheduledAlert
{
    public function __construct(private LowStock $lowStock) {}

    public function type(): NotificationType
    {
        return NotificationType::LowStock;
    }

    /**
     * @return iterable<DueAlert>
     */
    public function due(): iterable
    {
        $logistics = User::permission('transfers.create')->whereNull('deactivated_at')->get();

        foreach ($this->lowStock->alerts() as $low) {
            $item = $low['item']->resource;

            yield new DueAlert($item->id, "{$item->name}: {$low['warehouse_quantity']} / {$low['min_stock']}", $logistics, $low['since']);
        }
    }
}
