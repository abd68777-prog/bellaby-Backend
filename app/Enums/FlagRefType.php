<?php

namespace App\Enums;

/**
 * The record a monitoring flag is about.
 */
enum FlagRefType: string
{
    case Visit = 'visit';
    case AttendanceSession = 'attendance_session';
    case VisitPoint = 'visit_point';
    case StockDiscrepancy = 'stock_discrepancy';
    case SyncBatch = 'sync_batch';
    // The person themselves: a day they never began has no record.
    case User = 'user';
}
