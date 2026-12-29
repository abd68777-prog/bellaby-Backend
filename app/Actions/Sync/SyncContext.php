<?php

namespace App\Actions\Sync;

use App\Models\SyncBatch;
use App\Models\User;

/**
 * Whose push is being taken.
 */
final readonly class SyncContext
{
    public function __construct(
        public User $rep,
        public SyncBatch $batch,
    ) {}
}
