<?php

namespace App\Enums;

enum RecallEventType: string
{
    case Suspend = 'SUSPEND';
    case Unsuspend = 'UNSUSPEND';
}
