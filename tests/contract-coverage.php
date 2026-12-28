<?php

/*
 * Reports how much of docs/openapi.yml the last test run covered. It fails when a
 * built operation has no test, or below --min.
 *
 *     php tests/contract-coverage.php --clear     before the tests
 *     php tests/contract-coverage.php --min=100   after them
 */

use App\Http\Controllers\NotImplementedController;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route;
use Tests\Support\ContractCoverage;
use Tests\Support\StrictContract;

require __DIR__.'/../vendor/autoload.php';

$options = getopt('', ['clear', 'min:']);
$coverage = ContractCoverage::ofTheTestRun();

if (isset($options['clear'])) {
    $coverage->clear();

    exit(0);
}

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$operations = array_fill_keys(StrictContract::operationNames(), false);

foreach (Route::getRoutes()->getRoutes() as $route) {
    foreach ($route->methods() as $method) {
        $name = StrictContract::operationName($method, substr($route->uri(), strlen('api/v1')));

        if (isset($operations[$name]) && str_starts_with($route->uri(), 'api/v1/')) {
            $operations[$name] = $route->getControllerClass() !== NotImplementedController::class;
        }
    }
}

$report = $coverage->report($operations, (float) ($options['min'] ?? 0));

echo $report['text'];

exit($report['passes'] ? 0 : 1);
