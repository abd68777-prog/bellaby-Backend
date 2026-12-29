<?php

namespace App\Enums;

/**
 * Where a representative's today stands: the contract's `day_state`.
 */
enum DayState: string
{
    case NotStarted = 'NOT_STARTED';
    case Open = 'OPEN';
    case Ended = 'ENDED';
    case Holiday = 'HOLIDAY';
}
