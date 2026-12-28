<?php

namespace App\Models;

use Database\Factories\ItemPriceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * A sale price of a product.
 */
class ItemPrice extends PricePeriod
{
    /** @use HasFactory<ItemPriceFactory> */
    use HasFactory;

    /**
     * Without the amount: holders of `audit.view`, such as Monitoring, may not
     * see sale prices. Unit costs they see in visits, so those keep theirs.
     *
     * @return array<string, mixed>
     */
    public function auditSnapshot(): array
    {
        return ['item_id' => $this->item_id, 'starts_on' => $this->starts_on];
    }
}
