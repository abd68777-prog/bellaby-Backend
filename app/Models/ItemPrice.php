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
}
