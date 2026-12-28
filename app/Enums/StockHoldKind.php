<?php

namespace App\Enums;

/**
 * Why stock that is still in its place is not available.
 */
enum StockHoldKind: string
{
    case InTransit = 'IN_TRANSIT';
    case Damage = 'DAMAGE';
}
