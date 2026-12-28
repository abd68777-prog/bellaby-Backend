<?php

namespace App\Enums;

/**
 * The kind of record a movement or a hold comes from.
 */
enum StockMovementRefType: string
{
    case StockReceipt = 'stock_receipt';
    case Transfer = 'transfer';
    case Delivery = 'delivery';
    case Visit = 'visit';
    case CustomerReturn = 'customer_return';
    case AgentReturn = 'agent_return';
    case WithdrawRequest = 'withdraw_request';
    case DamageReport = 'damage_report';
    case StockCount = 'stock_count';
    case StockDiscrepancy = 'stock_discrepancy';
    case SyncBatch = 'sync_batch';
}
