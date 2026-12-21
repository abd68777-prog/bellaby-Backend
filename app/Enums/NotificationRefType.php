<?php

namespace App\Enums;

/**
 * What a notification opens.
 */
enum NotificationRefType: string
{
    case AgentReturn = 'agent_return';
    case Batch = 'batch';
    case CustomerReturn = 'customer_return';
    case DailyReport = 'daily_report';
    case DamageReport = 'damage_report';
    case Deduction = 'deduction';
    case Delivery = 'delivery';
    case DepartmentRequest = 'department_request';
    case DeviceChangeRequest = 'device_change_request';
    case Dispute = 'dispute';
    case Flag = 'flag';
    case Investigation = 'investigation';
    case Item = 'item';
    case Leave = 'leave';
    case LegalDocument = 'legal_document';
    case MonthClosing = 'month_closing';
    case MonthWinner = 'month_winner';
    case PeriodicReport = 'periodic_report';
    case PlanRevision = 'plan_revision';
    case SampleRequest = 'sample_request';
    case SecurityEvent = 'security_event';
    case SiteMessage = 'site_message';
    case StockCount = 'stock_count';
    case Task = 'task';
    case Transfer = 'transfer';
    case WithdrawRequest = 'withdraw_request';
}
