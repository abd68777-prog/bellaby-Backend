<?php

namespace App\Enums;

/**
 * What a visitor of the website writes about.
 */
enum SiteMessageType: string
{
    case Inquiry = 'INQUIRY';
    case PharmacyPurchase = 'PHARMACY_PURCHASE';
    case Complaint = 'COMPLAINT';
}
