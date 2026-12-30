<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The contract's `x-roles`: locked roles that always exist. IT may add others.
 */
enum SystemRole: string
{
    use HasOptions;

    case Executive = 'executive';
    case SalesManager = 'sales_manager';
    case ScientificManager = 'scientific_manager';
    case Supervisor = 'supervisor';
    case Accounting = 'accounting';
    case Logistics = 'logistics';
    case WarehouseWorker = 'warehouse_worker';
    case Monitoring = 'monitoring';
    case Legal = 'legal';
    case It = 'it';
    case Agent = 'agent';
    case Rep = 'rep';

    public function label(): string
    {
        return match ($this) {
            self::Executive => 'المدير التنفيذي',
            self::SalesManager => 'مدير المبيعات',
            self::ScientificManager => 'مدير المكتب العلمي',
            self::Supervisor => 'السوبرفايزر',
            self::Accounting => 'مدير المحاسبة',
            self::Logistics => 'اللوجستي',
            self::WarehouseWorker => 'عامل المستودع',
            self::Monitoring => 'المراقبة والتقييم',
            self::Legal => 'القانوني',
            self::It => 'IT',
            self::Agent => 'الوكيل',
            self::Rep => 'المندوب',
        };
    }

    public function platform(): UserType
    {
        return $this === self::Rep ? UserType::Rep : UserType::Web;
    }

    /**
     * The roles with a monthly score: all but the executive's. A role added
     * later has none.
     *
     * @return list<self>
     */
    public static function rated(): array
    {
        return array_values(array_filter(self::cases(), fn (self $role): bool => Kpi::of($role) !== []));
    }
}
