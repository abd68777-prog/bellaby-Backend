<?php

namespace App\Enums;

enum SiteMessageStatus: string
{
    case New = 'NEW';
    case Handled = 'HANDLED';
}
