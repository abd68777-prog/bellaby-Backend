<?php

namespace App\Enums;

enum VisitPointDisabledReason: string
{
    case Rejected = 'REJECTED';
    case Merged = 'MERGED';
    case Manual = 'MANUAL';
}
