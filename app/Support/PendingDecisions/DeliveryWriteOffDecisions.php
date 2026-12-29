<?php

namespace App\Support\PendingDecisions;

use App\Enums\DeliveryRequestType;
use App\Enums\PendingDecisionKind;

final class DeliveryWriteOffDecisions extends DeliveryDecisions
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::DeliveryWriteOff;
    }

    protected function requestType(): DeliveryRequestType
    {
        return DeliveryRequestType::WriteOff;
    }
}
