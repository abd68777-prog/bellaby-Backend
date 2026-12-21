<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum FlagType: string
{
    use HasOptions;

    case OutOfRange = 'OUT_OF_RANGE';
    case MockLocation = 'MOCK_LOCATION';
    case ClockSkew = 'CLOCK_SKEW';
    case DuplicateVisit = 'DUPLICATE_VISIT';
    case AutoClosed = 'AUTO_CLOSED';
    case DuplicatePoint = 'DUPLICATE_POINT';
    case NewVisitPoint = 'NEW_VISIT_POINT';
    case StockDiscrepancy = 'STOCK_DISCREPANCY';
    case Attendance = 'ATTENDANCE';
    case PhotoPending = 'PHOTO_PENDING';

    public function label(): string
    {
        return match ($this) {
            self::OutOfRange => 'خارج نطاق الجهة',
            self::MockLocation => 'موقع مزوَّر',
            self::ClockSkew => 'انحراف ساعة الجهاز',
            self::DuplicateVisit => 'زيارة مكررة',
            self::AutoClosed => 'إغلاق آلي',
            self::DuplicatePoint => 'جهة مكررة',
            self::NewVisitPoint => 'جهة جديدة',
            self::StockDiscrepancy => 'فرق مخزون',
            self::Attendance => 'دوام',
            self::PhotoPending => 'صورة معلّقة',
        };
    }
}
