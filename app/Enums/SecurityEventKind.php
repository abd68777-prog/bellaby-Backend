<?php

namespace App\Enums;

enum SecurityEventKind: string
{
    case UnboundDevice = 'UNBOUND_DEVICE';
    case UnknownEmail = 'UNKNOWN_EMAIL';
    case BlockedAttempt = 'BLOCKED_ATTEMPT';
}
