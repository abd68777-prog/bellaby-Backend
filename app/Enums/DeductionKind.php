<?php

namespace App\Enums;

/**
 * Whether an entry deducts or takes a deduction back.
 */
enum DeductionKind: string
{
    case Original = 'ORIGINAL';
    case Reversal = 'REVERSAL';
}
