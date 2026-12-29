<?php

namespace App\Enums;

enum DiscrepancySource: string
{
    case StockCount = 'STOCK_COUNT';
    case OfflineConflict = 'OFFLINE_CONFLICT';
    case WithdrawOnBehalf = 'WITHDRAW_ON_BEHALF';
    case AgentReturn = 'AGENT_RETURN';
    case WithdrawHandover = 'WITHDRAW_HANDOVER';
}
