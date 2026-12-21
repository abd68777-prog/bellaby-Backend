<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum IntelType: string
{
    use HasOptions;

    case CompetitorPrice = 'COMPETITOR_PRICE';
    case NewProduct = 'NEW_PRODUCT';
    case CompetitorOffer = 'COMPETITOR_OFFER';
    case RequestedProduct = 'REQUESTED_PRODUCT';
    case StagnantProduct = 'STAGNANT_PRODUCT';

    public function label(): string
    {
        return match ($this) {
            self::CompetitorPrice => 'سعر منافس',
            self::NewProduct => 'منتج جديد',
            self::CompetitorOffer => 'عرض منافس',
            self::RequestedProduct => 'منتج مطلوب',
            self::StagnantProduct => 'منتج راكد',
        };
    }
}
