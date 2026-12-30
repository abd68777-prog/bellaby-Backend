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

    public function label(): string
    {
        return match ($this) {
            self::Inquiry => 'استفسار',
            self::PharmacyPurchase => 'صيدلية تريد الشراء',
            self::Complaint => 'شكوى',
        };
    }
}
