<?php

namespace App\Enums;

/**
 * The boards of `GET /dashboard/summary`. Whoever may open several gets the
 * first of them in this order.
 */
enum DashboardKind: string
{
    case Warehouse = 'warehouse';
    case Supervisor = 'supervisor';
    case SalesManager = 'sales_manager';
    case ScientificManager = 'scientific_manager';
    case Accounting = 'accounting';
    case Agent = 'agent';

    public function permission(): string
    {
        return "dashboard.{$this->value}";
    }
}
