<?php

namespace App\Support\PendingDecisions;

use App\Enums\DeliveryRequestType;
use App\Enums\PendingDecisionKind;

final class DeliveryCancelDecisions extends DeliveryDecisions
{
    public function kind(): PendingDecisionKind
    {
        return PendingDecisionKind::DeliveryCancel;
    }

    protected function requestType(): DeliveryRequestType
    {
        return DeliveryRequestType::Cancel;
    }
}
