<?php

namespace App\Enums;

/**
 * How much the company stands to lose by a dispute.
 */
enum DisputeRisk: string
{
    case Low = 'LOW';
    case Medium = 'MEDIUM';
    case High = 'HIGH';
}
