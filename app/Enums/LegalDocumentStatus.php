<?php

namespace App\Enums;

/**
 * Read from the dates by `LegalDocument::scopeWithStatus`, and not stored.
 */
enum LegalDocumentStatus: string
{
    case Active = 'ACTIVE';
    case Expiring = 'EXPIRING';
    case Expired = 'EXPIRED';
    case IntentionallyExpired = 'INTENTIONALLY_EXPIRED';
}
