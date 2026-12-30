<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The contract's `x-roles` and `x-permissions-catalog`. Safe to run on every
 * deployment: it restores the system roles and leaves the roles IT created
 * and the job descriptions as they are.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Permission key => [label, roles that hold it].
     *
     * @var array<string, array{string, list<SystemRole>}>
     */
    private const array PERMISSIONS = [
        'access_logs.view' => ['سجل الاطلاع على السري', [SystemRole::Executive, SystemRole::Monitoring]],
        'accounting.reports' => ['تقريرا الدوام والخصومات', [SystemRole::Accounting, SystemRole::Executive]],
        'agent_returns.create' => ['طلب إرجاع للمستودع (الوكيل عن نفسه)', [SystemRole::Agent]],
        'agent_returns.create_on_behalf' => ['إرجاع عن وكيل معطَّل', [SystemRole::SalesManager]],
        'agent_returns.receive' => ['استلام إرجاع الوكيل', [SystemRole::Logistics]],
        'agent_stock.view' => ['رصيدي (الوكيل)', [SystemRole::Agent]],
        'agents.manage' => ['إضافة الوكلاء وتعديلهم', [SystemRole::Executive, SystemRole::SalesManager]],
        'agents.view' => ['قراءة الوكلاء وصفحاتهم', [SystemRole::Executive, SystemRole::SalesManager, SystemRole::Accounting]],
        'app_versions.manage' => ['إصدارات التطبيق', [SystemRole::It]],
        'attendance.view' => ['الدوام', [SystemRole::Supervisor, SystemRole::ScientificManager, SystemRole::Monitoring, SystemRole::Accounting, SystemRole::Executive]],
        'audit.view' => ['سجل التدقيق', [SystemRole::Executive, SystemRole::Monitoring]],
        'batches.suspend' => ['إيقاف دفعة', [SystemRole::Executive, SystemRole::Logistics]],
        'batches.unsuspend' => ['فك إيقاف دفعة', [SystemRole::Executive]],
        'batches.view' => ['الدفعات وتتبع السحب', [SystemRole::Executive, SystemRole::Logistics, SystemRole::WarehouseWorker, SystemRole::SalesManager]],
        'budgets.manage' => ['الميزانية وبنود المصاريف', [SystemRole::Executive]],
        'complaints.view' => ['شكاوى الموقع للاطلاع', [SystemRole::Monitoring]],
        'contracts.manage' => ['العقد والراتب', [SystemRole::Executive, SystemRole::Accounting]],
        'customers.create' => ['إضافة العملاء', [SystemRole::Agent]],
        'customers.view' => ['قراءة كل العملاء', [SystemRole::Executive, SystemRole::SalesManager]],
        'daily_reports.rate' => ['تقييم التقارير اليومية', [SystemRole::Supervisor]],
        'daily_reports.view' => ['قراءة التقارير اليومية', [SystemRole::ScientificManager, SystemRole::Monitoring, SystemRole::Executive]],
        'damage.create' => ['رفع تقرير تالف', [SystemRole::Agent, SystemRole::Logistics]],
        'damage.view' => ['سجل التالف (قراءة)', [SystemRole::Logistics, SystemRole::Executive, SystemRole::SalesManager]],
        'dashboard.accounting' => ['لوحة المحاسبة', [SystemRole::Accounting]],
        'dashboard.agent' => ['لوحة الوكيل', [SystemRole::Agent]],
        'dashboard.executive' => ['لوحة المدير التنفيذي', [SystemRole::Executive]],
        'dashboard.sales_manager' => ['لوحة مدير المبيعات', [SystemRole::SalesManager]],
        'dashboard.scientific_manager' => ['لوحة المكتب العلمي', [SystemRole::ScientificManager]],
        'dashboard.supervisor' => ['لوحة السوبرفايزر', [SystemRole::Supervisor]],
        'dashboard.warehouse' => ['لوحة المستودع', [SystemRole::Logistics, SystemRole::WarehouseWorker]],
        'deductions.create' => ['تسجيل الخصم وعكسه', [SystemRole::Executive]],
        'deductions.view' => ['الخصومات', [SystemRole::Executive, SystemRole::Accounting]],
        'delegations.manage' => ['التفويض', [SystemRole::Executive]],
        'deliveries.approve' => ['قرار الإلغاء والشطب', [SystemRole::Executive]],
        'deliveries.collect' => ['التحصيل وطلب الإلغاء أو الشطب', [SystemRole::Agent]],
        'deliveries.create' => ['تسجيل التسليم', [SystemRole::Agent]],
        'deliveries.view' => ['الاطلاع على كل التسليمات', [SystemRole::SalesManager, SystemRole::Accounting, SystemRole::Executive]],
        'department_requests.view' => ['الطلبات بين الأقسام', [SystemRole::Executive, SystemRole::SalesManager, SystemRole::ScientificManager, SystemRole::Accounting, SystemRole::Logistics, SystemRole::Monitoring, SystemRole::Legal, SystemRole::It]],
        'devices.manage' => ['الأجهزة وطلبات التغيير', [SystemRole::It]],
        'disputes.decide' => ['قرار النزاع', [SystemRole::Executive]],
        'disputes.manage' => ['إدارة ملفات النزاع', [SystemRole::Legal]],
        'disputes.refer' => ['إحالة دين للقانوني', [SystemRole::SalesManager, SystemRole::Legal, SystemRole::Executive]],
        'disputes.view' => ['النزاعات', [SystemRole::Legal, SystemRole::Executive]],
        'expenses.enter' => ['المصروف الفعلي', [SystemRole::Accounting]],
        'flags.decide' => ['معالجة العلامات', [SystemRole::Monitoring]],
        'flags.view' => ['العلامات وفروقات المخزون', [SystemRole::Monitoring, SystemRole::Executive]],
        'geo.manage' => ['الهيكل الجغرافي', [SystemRole::Executive]],
        'holidays.manage' => ['العطل الرسمية', [SystemRole::Executive]],
        'investigations.decide' => ['قرار التحقيق', [SystemRole::Executive]],
        'investigations.manage' => ['إدارة ملفات التحقيق', [SystemRole::Monitoring]],
        'investigations.view' => ['ملفات التحقيق', [SystemRole::Monitoring, SystemRole::Executive]],
        'items.manage' => ['الأصناف', [SystemRole::Executive]],
        'kpi.manage' => ['الأوزان ومجموعات المقارنة', [SystemRole::Executive]],
        'leaves.approve' => ['قرار الإجازات (المدير المباشر)', [SystemRole::Executive, SystemRole::SalesManager, SystemRole::ScientificManager, SystemRole::Supervisor, SystemRole::Accounting, SystemRole::Logistics, SystemRole::Monitoring, SystemRole::Legal, SystemRole::It]],
        'leaves.create' => ['طلب إجازة', [SystemRole::Executive, SystemRole::SalesManager, SystemRole::ScientificManager, SystemRole::Supervisor, SystemRole::Accounting, SystemRole::Logistics, SystemRole::WarehouseWorker, SystemRole::Monitoring, SystemRole::Legal, SystemRole::It, SystemRole::Rep]],
        'leaves.view_all' => ['كل الإجازات للاطلاع', [SystemRole::Accounting]],
        'legal.manage' => ['إدارة الوثائق القانونية', [SystemRole::Legal]],
        'legal.view' => ['الوثائق القانونية', [SystemRole::Legal, SystemRole::Executive]],
        'lists.manage' => ['قوائم الإعدادات', [SystemRole::Executive]],
        'locations.manage' => ['مواقع المستودع', [SystemRole::Executive, SystemRole::Logistics]],
        'manager_visits.create' => ['زيارات مدير المبيعات', [SystemRole::SalesManager]],
        'market_intel.view' => ['معلومات السوق', [SystemRole::ScientificManager, SystemRole::SalesManager, SystemRole::Executive]],
        'month_closings.view' => ['إغلاق الشهر', [SystemRole::Executive, SystemRole::Accounting]],
        'month_winners.approve' => ['موظف الشهر', [SystemRole::Executive]],
        'pending_decisions.view' => ['بانتظار قراري', [SystemRole::Executive, SystemRole::SalesManager, SystemRole::ScientificManager, SystemRole::Supervisor, SystemRole::Accounting, SystemRole::Logistics, SystemRole::Monitoring, SystemRole::Legal, SystemRole::It]],
        'periodic_reports.create' => ['كتابة التقرير الدوري', [SystemRole::SalesManager, SystemRole::ScientificManager, SystemRole::Supervisor, SystemRole::Accounting, SystemRole::Logistics, SystemRole::Monitoring, SystemRole::Legal, SystemRole::It]],
        'periodic_reports.decide' => ['قرار التقرير الدوري', [SystemRole::Executive]],
        'periodic_reports.review' => ['مراجعة التقرير الدوري', [SystemRole::Monitoring]],
        'plans.approve' => ['اعتماد تعديل الخطة', [SystemRole::Executive]],
        'plans.view' => ['الخطة الشهرية لقسمه', [SystemRole::SalesManager, SystemRole::ScientificManager]],
        'prices.manage' => ['الأسعار وتكلفة الوحدة', [SystemRole::Executive]],
        'ratings.manual' => ['التقييم اليدوي', [SystemRole::Executive]],
        'receivables.view' => ['المستحقات', [SystemRole::SalesManager, SystemRole::Accounting, SystemRole::Executive]],
        'reps.view' => ['المندوبون', [SystemRole::ScientificManager, SystemRole::Supervisor]],
        'returns.create' => ['مرتجع الصيدلية والتالف (الوكيل)', [SystemRole::Agent]],
        'returns.decide' => ['قرارات المرتجع والتالف والإرجاع', [SystemRole::Executive, SystemRole::SalesManager]],
        'roles.manage' => ['الأدوار والصلاحيات', [SystemRole::It, SystemRole::Executive]],
        'sample_requests.create' => ['طلب عينات لمندوب', [SystemRole::ScientificManager]],
        'sample_stock.view' => ['أرصدة عينات المندوبين', [SystemRole::ScientificManager, SystemRole::Supervisor]],
        'scores.view' => ['النقاط الشهرية', [SystemRole::Executive, SystemRole::Monitoring]],
        'security.manage' => ['المحاولات والحظر', [SystemRole::It]],
        'settings.manage' => ['الإعدادات العامة', [SystemRole::Executive]],
        'site.manage' => ['محتوى الموقع', [SystemRole::It]],
        'site_messages.handle' => ['معالجة رسائل الموقع', [SystemRole::SalesManager]],
        'site_messages.view' => ['رسائل الموقع', [SystemRole::SalesManager, SystemRole::Executive]],
        'stock.receive' => ['إدخال البضاعة وسجله', [SystemRole::Logistics]],
        'stock.view' => ['الأرصدة', [SystemRole::Logistics, SystemRole::WarehouseWorker, SystemRole::Executive, SystemRole::Supervisor]],
        'stock_counts.approve' => ['اعتماد الجرد', [SystemRole::Executive]],
        'stock_counts.count' => ['عدّ الجرد', [SystemRole::Logistics, SystemRole::WarehouseWorker]],
        'stock_counts.create' => ['إنشاء الجرد وإلغاؤه', [SystemRole::Logistics]],
        'stock_movements.view' => ['حركات المخزون', [SystemRole::Logistics, SystemRole::Executive]],
        'stock_receipts.reverse' => ['عكس الإدخال', [SystemRole::Logistics, SystemRole::Executive]],
        'tasks.resolve_overdue' => ['قرار المهام المتأخرة', [SystemRole::Executive]],
        'tasks.view' => ['المهام', [SystemRole::Executive, SystemRole::SalesManager, SystemRole::ScientificManager, SystemRole::Supervisor, SystemRole::Accounting, SystemRole::Logistics, SystemRole::WarehouseWorker, SystemRole::Monitoring, SystemRole::Legal, SystemRole::It]],
        'transfers.create' => ['الصرف ومعالجة طلبات العينات', [SystemRole::Logistics]],
        'transfers.receive' => ['استلام الصرف (الوكيل)', [SystemRole::Agent]],
        'transfers.view' => ['قراءة الصرف', [SystemRole::Logistics, SystemRole::Executive, SystemRole::SalesManager]],
        'users.manage' => ['إدارة الحسابات', [SystemRole::It]],
        'users.view' => ['المستخدمون', [SystemRole::It, SystemRole::Executive]],
        'visit_points.manage' => ['تعديل جهات الزيارة', [SystemRole::ScientificManager, SystemRole::Monitoring]],
        'visit_points.merge' => ['دمج الجهات والجهات الجديدة', [SystemRole::Monitoring]],
        'visit_points.view' => ['جهات الزيارة', [SystemRole::ScientificManager, SystemRole::Supervisor, SystemRole::Monitoring, SystemRole::SalesManager, SystemRole::Executive]],
        'visits.decide' => ['قرار الزيارات', [SystemRole::Monitoring]],
        'visits.view' => ['الزيارات', [SystemRole::Supervisor, SystemRole::ScientificManager, SystemRole::Monitoring, SystemRole::Executive]],
        'withdraw.confirm_on_behalf' => ['تأكيد السحب عن مندوب معطَّل', [SystemRole::Logistics]],
        'withdraw.create' => ['طلبات السحب', [SystemRole::Logistics]],
    ];

    /**
     * What a temporary delegation passes on.
     *
     * @var list<string>
     */
    private const array DELEGABLE = [
        'batches.unsuspend',
        'deliveries.approve',
        'leaves.approve',
        'periodic_reports.decide',
        'plans.approve',
        'returns.decide',
        'stock_counts.approve',
        'tasks.resolve_overdue',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedPermissions();
            $this->seedRoles();
            $this->grantPermissions();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seedPermissions(): void
    {
        $permissions = [];

        foreach (self::PERMISSIONS as $key => [$label]) {
            $permissions[] = [
                'name' => $key,
                'guard_name' => config('auth.defaults.guard'),
                'label' => $label,
                'is_delegable' => in_array($key, self::DELEGABLE, true),
            ];
        }

        Permission::query()->upsert($permissions, ['name', 'guard_name'], ['label', 'is_delegable']);
        Permission::query()->whereNotIn('name', array_keys(self::PERMISSIONS))->delete();
    }

    private function seedRoles(): void
    {
        $roles = array_map(fn (SystemRole $role): array => [
            'name' => $role->value,
            'guard_name' => config('auth.defaults.guard'),
            'label' => $role->label(),
            'platform' => $role->platform()->value,
            'is_system' => true,
        ], SystemRole::cases());

        Role::query()->upsert($roles, ['name', 'guard_name'], ['label', 'platform', 'is_system']);
    }

    private function grantPermissions(): void
    {
        $roleIds = Role::query()->where('is_system', true)->pluck('id', 'name');
        $permissionIds = Permission::query()->pluck('id', 'name');
        $grants = [];

        foreach (self::PERMISSIONS as $key => [, $roles]) {
            foreach ($roles as $role) {
                $grants[] = ['permission_id' => $permissionIds[$key], 'role_id' => $roleIds[$role->value]];
            }
        }

        DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
        DB::table('role_has_permissions')->insert($grants);
    }
}
