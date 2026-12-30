<?php

namespace App\Enums;

/**
 * Why a legal document has a version. An amendment leaves its dates.
 */
enum LegalDocumentVersionKind: string
{
    case Initial = 'INITIAL';
    case Amendment = 'AMENDMENT';
    case Renewal = 'RENEWAL';
}
