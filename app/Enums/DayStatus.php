<?php

namespace App\Enums;

/**
 * How a row of the attendance list counts: the contract's `day_status`.
 */
enum DayStatus: string
{
    case Open = 'OPEN';
    case FullDay = 'FULL_DAY';
    case ShortDay = 'SHORT_DAY';
    case AutoClosed = 'AUTO_CLOSED';
    case Holiday = 'HOLIDAY';
    case Absent = 'ABSENT';
}
