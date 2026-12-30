<?php

namespace App\Enums;

/**
 * What a target of a monthly plan counts.
 */
enum PlanMetric: string
{
    case Visits = 'VISITS';
    case CategoryVisits = 'CATEGORY_VISITS';
    case ItemDiscussions = 'ITEM_DISCUSSIONS';
    case ItemSamples = 'ITEM_SAMPLES';
    case SalesValue = 'SALES_VALUE';
    case NewCustomers = 'NEW_CUSTOMERS';
    case ManagerVisits = 'MANAGER_VISITS';
    case ItemSalesValue = 'ITEM_SALES_VALUE';

    /**
     * Those a department plans by. Empty for one that has no targets in numbers.
     *
     * @return list<self>
     */
    public static function of(Department $department): array
    {
        return match ($department) {
            Department::ScientificOffice => [self::Visits, self::CategoryVisits, self::ItemDiscussions, self::ItemSamples],
            Department::Sales => [self::SalesValue, self::NewCustomers, self::ManagerVisits, self::ItemSalesValue],
            default => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Visits => 'الزيارات',
            self::CategoryVisits => 'زيارات الفئات',
            self::ItemDiscussions => 'نقاشات المنتجات',
            self::ItemSamples => 'العينات الموزّعة',
            self::SalesValue => 'قيمة المبيعات',
            self::NewCustomers => 'العملاء الجدد',
            self::ManagerVisits => 'زيارات مدير المبيعات',
            self::ItemSalesValue => 'مبيعات المنتجات',
        };
    }

    public function type(): TargetType
    {
        return match ($this) {
            self::Visits => TargetType::Visits,
            self::CategoryVisits => TargetType::Category,
            self::ItemDiscussions, self::ItemSamples => TargetType::Product,
            self::SalesValue, self::NewCustomers, self::ManagerVisits => TargetType::Sales,
            self::ItemSalesValue => TargetType::SalesItem,
        };
    }

    /**
     * The fields that every row of it has.
     *
     * @return list<string>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::Visits, self::ManagerVisits => [],
            self::CategoryVisits => ['visit_point_type_id'],
            self::ItemDiscussions, self::ItemSamples, self::ItemSalesValue => ['item_id'],
            self::SalesValue, self::NewCustomers => ['agent_id', 'region_id'],
        };
    }

    /**
     * The field that splits a row further. A row without it counts all of them.
     */
    public function optionalDimension(): ?string
    {
        return match ($this) {
            self::CategoryVisits => 'specialty_id',
            self::ManagerVisits => 'region_id',
            default => null,
        };
    }

    /**
     * The only items it is planned for.
     */
    public function itemType(): ItemType
    {
        return $this === self::ItemSamples ? ItemType::Sample : ItemType::Product;
    }

    /**
     * An amount of dollars. Everything else is counted, so its target is whole.
     */
    public function isMoney(): bool
    {
        return $this === self::SalesValue || $this === self::ItemSalesValue;
    }
}
