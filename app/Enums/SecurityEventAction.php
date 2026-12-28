<?php

namespace App\Enums;

enum SecurityEventAction: string
{
    case Blocked = 'BLOCKED';
    case Ignored = 'IGNORED';
}
