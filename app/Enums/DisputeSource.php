<?php

namespace App\Enums;

/**
 * Whether a legal file was opened as such, or by referring a debt.
 */
enum DisputeSource: string
{
    case Direct = 'DIRECT';
    case Referral = 'REFERRAL';
}
