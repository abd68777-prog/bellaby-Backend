<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Support\Stock\LowStock;
use Illuminate\Http\JsonResponse;

class LowStockController extends Controller
{
    public function __invoke(LowStock $lowStock): JsonResponse
    {
        return new JsonResponse(['data' => $lowStock->alerts()]);
    }
}
