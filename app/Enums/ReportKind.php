<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Carbon\CarbonImmutable;

enum ReportKind: string
{
    use HasOptions;

    case Daily = 'DAILY';
    case Weekly = 'WEEKLY';
    case Monthly = 'MONTHLY';
    case Quarterly = 'QUARTERLY';
    case Annual = 'ANNUAL';
    case Exceptional = 'EXCEPTIONAL';

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'يومي',
            self::Weekly => 'أسبوعي',
            self::Monthly => 'شهري',
            self::Quarterly => 'ربعي',
            self::Annual => 'سنوي',
            self::Exceptional => 'استثنائي',
        };
    }

    /**
     * The work days after its period to send it in. Null for one that is
     * optional.
     */
    public function workDaysToSubmit(): ?int
    {
        return match ($this) {
            self::Monthly => 3,
            self::Quarterly => 7,
            self::Annual => 14,
            default => null,
        };
    }

    /**
     * Whether its figures are added up from those of its months.
     */
    public function isOfSeveralMonths(): bool
    {
        return $this === self::Quarterly || $this === self::Annual;
    }

    /**
     * The first day of its last period that was over before a date. Mandatory
     * kinds only.
     */
    public function lastPeriodStart(CarbonImmutable $today): CarbonImmutable
    {
        return match ($this) {
            self::Quarterly => $today->startOfQuarter()->subMonths(3),
            self::Annual => $today->startOfYear()->subYear(),
            default => $today->startOfMonth()->subMonth(),
        };
    }

    public function lastDayFrom(CarbonImmutable $start): CarbonImmutable
    {
        return match ($this) {
            self::Quarterly => $start->endOfQuarter(),
            self::Annual => $start->endOfYear(),
            default => $start->endOfMonth(),
        };
    }
}
