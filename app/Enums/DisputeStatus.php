<?php

namespace App\Enums;

enum DisputeStatus: string
{
    case Stage1 = 'STAGE_1';
    case Stage2 = 'STAGE_2';
    case Stage3 = 'STAGE_3';
    case Stage4 = 'STAGE_4';
    case Stage5 = 'STAGE_5';
    case Stage6 = 'STAGE_6';
    case Stage7 = 'STAGE_7';
    case AwaitingDecision = 'AWAITING_DECISION';
    case Closed = 'CLOSED';
    case ClosedResolved = 'CLOSED_RESOLVED';

    /**
     * @return list<self>
     */
    public static function closed(): array
    {
        return [self::Closed, self::ClosedResolved];
    }
}
