<?php

namespace App\Enums;

/**
 * What the raw value of an indicator counts.
 */
enum KpiUnit: string
{
    case Percent = 'PERCENT';
    case Count = 'COUNT';
    case Money = 'MONEY';
    case Rating = 'RATING';
    case Hours = 'HOURS';
}
