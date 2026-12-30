<?php

namespace App\Enums;

/**
 * Whether the executive took what the legal department recommended.
 */
enum DisputeDecisionType: string
{
    case ApprovedRecommendation = 'APPROVED_RECOMMENDATION';
    case OtherSolution = 'OTHER_SOLUTION';
}
