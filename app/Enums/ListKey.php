<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The lists the company fills in its settings.
 */
enum ListKey: string
{
    use HasOptions;

    case VisitPointTypes = 'visit_point_types';
    case Specialties = 'specialties';
    case VisitPurposes = 'visit_purposes';
    case VisitOutcomes = 'visit_outcomes';
    case NotMetReasons = 'not_met_reasons';
    case ReturnReasons = 'return_reasons';
    case DamageReasons = 'damage_reasons';
    case AgentReturnReasons = 'agent_return_reasons';
    case ManagerVisitPurposes = 'manager_visit_purposes';
    case ManagerVisitOutcomes = 'manager_visit_outcomes';

    public function label(): string
    {
        return match ($this) {
            self::VisitPointTypes => 'أنواع جهات الزيارة',
            self::Specialties => 'الاختصاصات',
            self::VisitPurposes => 'أهداف زيارة المندوب',
            self::VisitOutcomes => 'نتائج زيارة المندوب',
            self::NotMetReasons => 'أسباب عدم المقابلة',
            self::ReturnReasons => 'أسباب مرتجع الصيدلية',
            self::DamageReasons => 'أسباب التالف',
            self::AgentReturnReasons => 'أسباب إرجاع الوكيل للمستودع',
            self::ManagerVisitPurposes => 'أهداف زيارة مدير المبيعات',
            self::ManagerVisitOutcomes => 'نتائج زيارة مدير المبيعات',
        };
    }
}
