<?php

namespace App\Enums;

/**
 * Where the closing of a month stands.
 */
enum MonthState: string
{
    /** Its fifth work day of grace is not over. */
    case Open = 'OPEN';

    /** It should be closed by now, but something is missing. */
    case Waiting = 'WAITING';

    case Closed = 'CLOSED';
}
