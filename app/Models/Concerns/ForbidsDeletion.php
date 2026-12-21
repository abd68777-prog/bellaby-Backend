<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * For operations (transfers, deliveries, deductions, ...): they are cancelled
 * or reversed by a counter-entry, never deleted.
 */
trait ForbidsDeletion
{
    protected static function bootForbidsDeletion(): void
    {
        static::deleting(function (self $model): never {
            throw new LogicException(sprintf('[%s] records are never deleted: cancel or reverse them.', $model::class));
        });
    }
}
