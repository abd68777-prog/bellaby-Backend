<?php

namespace App\Enums;

/**
 * The three settings pages, each saved and logged on its own.
 */
enum SettingGroup: string
{
    case General = 'general';
    case AppVersion = 'app_version';
    case Site = 'site';

    public function auditAction(): AuditAction
    {
        return match ($this) {
            self::General => AuditAction::SettingUpdate,
            self::AppVersion => AuditAction::AppVersionUpdate,
            self::Site => AuditAction::SiteSettingUpdate,
        };
    }

    /**
     * What holds until someone changes it: the contract's examples.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return match ($this) {
            self::General => [
                'workday_hours' => 8,
                'max_payment_term_days' => 30,
                'payment_alert_days_before' => 3,
                'expiry_alert_days' => 60,
                'visit_range_m' => 200,
                'duplicate_visit_window_days' => 7,
                'visit_auto_close_hours' => 2,
                'clock_skew_minutes' => 5,
                'transfer_unconfirmed_alert_hours' => 48,
                'flag_handling_work_hours' => 72,
                'contract_alert_days' => 30,
                'report_deadline_work_days' => ['MONTHLY' => 3, 'QUARTERLY' => 7, 'ANNUAL' => 14],
                'low_rep_sample_balance' => 10,
            ],
            // Nothing is published yet: no version is too old.
            self::AppVersion => ['min_app_version' => '0.0.0', 'latest_app_version' => '0.0.0', 'apk_url' => null],
            self::Site => ['breastfeeding_notice' => '', 'company_name' => 'Bellaby'],
        };
    }
}
