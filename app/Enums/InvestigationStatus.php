<?php

namespace App\Enums;

/**
 * Where an investigation stands: the seven stages in order, the wait for the
 * decision, and its two ends.
 */
enum InvestigationStatus: string
{
    case Stage1 = 'STAGE_1';
    case Stage2 = 'STAGE_2';
    case Stage3 = 'STAGE_3';
    case Stage4 = 'STAGE_4';
    case Stage5 = 'STAGE_5';
    case Stage6 = 'STAGE_6';
    case Stage7 = 'STAGE_7';
    case AwaitingDecision = 'AWAITING_DECISION';
    case Decided = 'DECIDED';
    case ClosedNoViolation = 'CLOSED_NO_VIOLATION';
}
