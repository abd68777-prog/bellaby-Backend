<?php

/*
 * Every route here is served under /api/v1, in one file per contract tag, with
 * the contract's guards, permissions (any one is enough) and Idempotency-Key.
 * RouteContractTest compares them. A route answers 501 until its controller is
 * written. Keep fixed paths above parameters: /users/options, then /users/{id}.
 */

require __DIR__.'/api/auth.php';
require __DIR__.'/api/users-it.php';
require __DIR__.'/api/settings.php';
require __DIR__.'/api/items-batches.php';
require __DIR__.'/api/stock.php';
require __DIR__.'/api/transfers.php';
require __DIR__.'/api/stock-counts-damage.php';
require __DIR__.'/api/agents-sales.php';
require __DIR__.'/api/returns.php';
require __DIR__.'/api/field.php';
require __DIR__.'/api/leaves.php';
require __DIR__.'/api/monitoring.php';
require __DIR__.'/api/tasks-requests.php';
require __DIR__.'/api/periodic-reports-plans.php';
require __DIR__.'/api/scoring-expenses.php';
require __DIR__.'/api/dashboards-reports.php';
require __DIR__.'/api/legal.php';
require __DIR__.'/api/website.php';
require __DIR__.'/api/public-website.php';
require __DIR__.'/api/mobile.php';
require __DIR__.'/api/system.php';
