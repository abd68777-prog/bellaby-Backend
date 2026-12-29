<?php

namespace App\Enums;

/**
 * Monitoring's review of a new point, which can be visited before it.
 */
enum VisitPointReviewState: string
{
    case PendingReview = 'PENDING_REVIEW';
    case Accepted = 'ACCEPTED';
    case Rejected = 'REJECTED';
}
