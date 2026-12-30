<?php

use App\Alerts\DailyReportRatingDueAlert;
use App\Alerts\ExpiryAlert;
use App\Alerts\FlagDueSoonAlert;
use App\Alerts\LegalDocumentExpiringAlert;
use App\Alerts\LowStockAlert;
use App\Alerts\MonthClosingWaitingAlert;
use App\Alerts\PaymentDueSoonAlert;
use App\Alerts\PaymentDueTodayAlert;
use App\Alerts\PaymentOverdueAlert;
use App\Alerts\PeriodicReportDueAlert;
use App\Alerts\TaskOverdueAlert;
use App\Alerts\TransferUnconfirmedAlert;

return [

    /*
    |--------------------------------------------------------------------------
    | Daily Alerts
    |--------------------------------------------------------------------------
    |
    | Classes that implement App\Alerts\ScheduledAlert. Each one runs every day
    | at this hour of the business timezone.
    |
    */

    'daily_at' => '08:00',

    'daily' => [
        PaymentDueSoonAlert::class,
        PaymentDueTodayAlert::class,
        PaymentOverdueAlert::class,
        DailyReportRatingDueAlert::class,
        FlagDueSoonAlert::class,
        TransferUnconfirmedAlert::class,
        ExpiryAlert::class,
        LowStockAlert::class,
        TaskOverdueAlert::class,
        MonthClosingWaitingAlert::class,
        PeriodicReportDueAlert::class,
        LegalDocumentExpiringAlert::class,
    ],

];
