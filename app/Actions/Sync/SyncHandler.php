<?php

namespace App\Actions\Sync;

use App\Exceptions\ApiException;
use Illuminate\Validation\ValidationException;

/**
 * Takes one kind of record of the app's push. `handle()` runs in a transaction
 * of its own.
 */
interface SyncHandler
{
    /**
     * The `client_uuid` of other records that this one relies on.
     *
     * @param  array<string, mixed>  $record
     * @return list<mixed>
     */
    public function references(array $record): array;

    /**
     * @param  array<string, mixed>  $record  As the phone sent it, with a `client_uuid`.
     *
     * @throws ValidationException When the record is malformed or points at nothing of the representative's.
     * @throws ApiException When the state of a document refuses it. Both undo what the record wrote.
     */
    public function handle(SyncContext $context, array $record): SyncOutcome;
}
