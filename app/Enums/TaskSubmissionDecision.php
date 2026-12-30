<?php

namespace App\Enums;

enum TaskSubmissionDecision: string
{
    case Accepted = 'ACCEPTED';
    case Rejected = 'REJECTED';
}
