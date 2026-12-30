<?php

namespace App\Http\Controllers\Dashboards;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboards\CoverageRequest;
use App\Http\Requests\Dashboards\DashboardSummaryRequest;
use App\Http\Requests\Dashboards\ExecutiveDashboardRequest;
use App\Models\User;
use App\Support\Dashboards\Coverage;
use App\Support\Dashboards\ExecutiveDashboard;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function summary(DashboardSummaryRequest $request, #[CurrentUser] User $viewer): JsonResponse
    {
        $dashboard = $request->dashboard();

        return new JsonResponse(['data' => ['kind' => $dashboard->kind(), ...$dashboard->figures($viewer, $request->criteria())]]);
    }

    public function executive(ExecutiveDashboardRequest $request, ExecutiveDashboard $dashboard, #[CurrentUser] User $viewer): JsonResponse
    {
        return new JsonResponse(['data' => $dashboard->figures($viewer, $request->month())]);
    }

    public function coverage(CoverageRequest $request, Coverage $coverage, #[CurrentUser] User $viewer): JsonResponse
    {
        return new JsonResponse($coverage->of($viewer, $request->month()));
    }
}
