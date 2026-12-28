<?php

namespace App\Models;

use Database\Factories\UnitCostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * What one unit of a sample or promotional material costs.
 */
class UnitCost extends PricePeriod
{
    /** @use HasFactory<UnitCostFactory> */
    use HasFactory;
}
