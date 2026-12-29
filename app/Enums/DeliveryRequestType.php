<?php

namespace App\Enums;

/**
 * Cancel: the delivery did not happen, so the goods come back. Write off: it
 * did, and will not be paid.
 */
enum DeliveryRequestType: string
{
    case Cancel = 'CANCEL';
    case WriteOff = 'WRITE_OFF';
}
