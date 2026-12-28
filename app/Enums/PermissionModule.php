<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Illuminate\Support\Str;
use LogicException;

/**
 * The groups of GET /permissions, after the contract's tags.
 */
enum PermissionModule: string
{
    use HasOptions;

    case UsersIt = 'users_it';
    case Settings = 'settings';
    case ItemsBatches = 'items_batches';
    case Stock = 'stock';
    case Transfers = 'transfers';
    case StockCountsDamage = 'stock_counts_damage';
    case AgentsSales = 'agents_sales';
    case Returns = 'returns';
    case Field = 'field';
    case Leaves = 'leaves';
    case Monitoring = 'monitoring';
    case TasksRequests = 'tasks_requests';
    case PeriodicReportsPlans = 'periodic_reports_plans';
    case ScoringExpenses = 'scoring_expenses';
    case DashboardsReports = 'dashboards_reports';
    case Legal = 'legal';
    case Website = 'website';
    case System = 'system';

    /**
     * @throws LogicException When a new kind of permission has no group yet.
     */
    public static function of(string $permission): self
    {
        $subject = Str::before($permission, '.');

        foreach (self::cases() as $module) {
            if (in_array($subject, $module->subjects(), true)) {
                return $module;
            }
        }

        throw new LogicException("Give the permission [{$permission}] a module.");
    }

    public function label(): string
    {
        return match ($this) {
            self::UsersIt => 'المستخدمون وتقنية المعلومات',
            self::Settings => 'الإعدادات',
            self::ItemsBatches => 'الأصناف والدفعات',
            self::Stock => 'المخزون',
            self::Transfers => 'الصرف والسحب',
            self::StockCountsDamage => 'الجرد والتالف',
            self::AgentsSales => 'الوكلاء والمبيعات',
            self::Returns => 'المرتجعات',
            self::Field => 'العمل الميداني',
            self::Leaves => 'الإجازات',
            self::Monitoring => 'المراقبة والتحقيق',
            self::TasksRequests => 'المهام والطلبات',
            self::PeriodicReportsPlans => 'التقارير الدورية والخطط',
            self::ScoringExpenses => 'النقاط والمصاريف',
            self::DashboardsReports => 'لوحات القيادة والتقارير',
            self::Legal => 'القانوني',
            self::Website => 'الموقع',
            self::System => 'النظام',
        };
    }

    /**
     * What stands before the dot in the module's permission keys.
     *
     * @return list<string>
     */
    private function subjects(): array
    {
        return match ($this) {
            self::UsersIt => ['users', 'reps', 'contracts', 'roles', 'devices', 'security', 'delegations'],
            self::Settings => ['settings', 'lists', 'geo', 'holidays', 'kpi'],
            self::ItemsBatches => ['items', 'prices', 'batches'],
            self::Stock => ['stock', 'stock_movements', 'stock_receipts', 'locations', 'sample_stock', 'agent_stock'],
            self::Transfers => ['transfers', 'sample_requests', 'withdraw'],
            self::StockCountsDamage => ['stock_counts', 'damage'],
            self::AgentsSales => ['agents', 'customers', 'deliveries', 'receivables'],
            self::Returns => ['returns', 'agent_returns'],
            self::Field => ['visit_points', 'visits', 'attendance', 'daily_reports', 'market_intel', 'manager_visits'],
            self::Leaves => ['leaves'],
            self::Monitoring => ['flags', 'investigations'],
            self::TasksRequests => ['tasks', 'department_requests', 'deductions'],
            self::PeriodicReportsPlans => ['periodic_reports', 'plans'],
            self::ScoringExpenses => ['scores', 'ratings', 'month_closings', 'month_winners', 'budgets', 'expenses'],
            self::DashboardsReports => ['dashboard', 'accounting'],
            self::Legal => ['legal', 'disputes'],
            self::Website => ['site', 'site_messages', 'complaints'],
            self::System => ['pending_decisions', 'audit', 'access_logs', 'app_versions'],
        };
    }
}
