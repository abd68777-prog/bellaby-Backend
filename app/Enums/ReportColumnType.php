<?php

namespace App\Enums;

/**
 * How a report's column is shown.
 */
enum ReportColumnType: string
{
    case Text = 'string';
    case Integer = 'integer';
    case Number = 'number';
    case Money = 'money';
    case Date = 'date';
    case Badge = 'badge';
}
