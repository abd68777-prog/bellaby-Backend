<?php

namespace App\Enums;

enum BlockType: string
{
    case Device = 'DEVICE';
    case Email = 'EMAIL';
    case Phone = 'PHONE';
}
