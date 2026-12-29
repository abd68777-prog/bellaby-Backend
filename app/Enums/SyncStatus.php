<?php

namespace App\Enums;

/**
 * What became of one record of the app's push. All but `Rejected` are success:
 * the phone drops the record.
 */
enum SyncStatus: string
{
    case Created = 'CREATED';
    case Updated = 'UPDATED';
    case Duplicate = 'DUPLICATE';
    case Rejected = 'REJECTED';
}
