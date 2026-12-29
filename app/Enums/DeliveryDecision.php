<?php

namespace App\Enums;

enum DeliveryDecision: string
{
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
}
