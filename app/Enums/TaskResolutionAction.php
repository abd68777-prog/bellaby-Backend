<?php

namespace App\Enums;

/**
 * What may be decided on an overdue task.
 */
enum TaskResolutionAction: string
{
    case Deduct = 'DEDUCT';
    case DeductAndClose = 'DEDUCT_AND_CLOSE';
    case Close = 'CLOSE';

    public function deducts(): bool
    {
        return $this !== self::Close;
    }

    public function closes(): bool
    {
        return $this !== self::Deduct;
    }
}
