<?php

use App\Support\PendingDecisions\AgentReturnDecisions;
use App\Support\PendingDecisions\CustomerReturnDecisions;
use App\Support\PendingDecisions\DamageReportDecisions;
use App\Support\PendingDecisions\DeliveryCancelDecisions;
use App\Support\PendingDecisions\DeliveryWriteOffDecisions;
use App\Support\PendingDecisions\DeviceChangeDecisions;
use App\Support\PendingDecisions\DisputeDecisions;
use App\Support\PendingDecisions\InvestigationDecisions;
use App\Support\PendingDecisions\LeaveDecisions;
use App\Support\PendingDecisions\ManualRatingDecisions;
use App\Support\PendingDecisions\MonthWinnerDecisions;
use App\Support\PendingDecisions\OverdueTaskDecisions;
use App\Support\PendingDecisions\PeriodicReportDecisions;
use App\Support\PendingDecisions\PlanItemTaskDecisions;
use App\Support\PendingDecisions\PlanRevisionDecisions;
use App\Support\PendingDecisions\SecurityEventDecisions;
use App\Support\PendingDecisions\StockCountDecisions;

return [

    /*
    |--------------------------------------------------------------------------
    | Pending Decisions
    |--------------------------------------------------------------------------
    |
    | Classes that implement App\Support\PendingDecisions\PendingDecisionSource.
    | Together they fill the "waiting for my decision" inbox and its badge.
    |
    */

    'sources' => [
        DeviceChangeDecisions::class,
        SecurityEventDecisions::class,
        StockCountDecisions::class,
        DamageReportDecisions::class,
        DeliveryCancelDecisions::class,
        DeliveryWriteOffDecisions::class,
        CustomerReturnDecisions::class,
        AgentReturnDecisions::class,
        PeriodicReportDecisions::class,
        PlanRevisionDecisions::class,
        PlanItemTaskDecisions::class,
        LeaveDecisions::class,
        OverdueTaskDecisions::class,
        ManualRatingDecisions::class,
        MonthWinnerDecisions::class,
        InvestigationDecisions::class,
        DisputeDecisions::class,
    ],

];
