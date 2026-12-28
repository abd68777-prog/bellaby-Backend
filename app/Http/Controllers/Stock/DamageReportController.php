<?php

namespace App\Http\Controllers\Stock;

use App\Actions\SaveDamageReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\DamageReports\DecideDamageReportRequest;
use App\Http\Requests\DamageReports\ListDamageReportsRequest;
use App\Http\Requests\DamageReports\StoreDamageReportRequest;
use App\Http\Resources\DamageReportResource;
use App\Models\DamageReport;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DamageReportController extends Controller
{
    public function index(ListDamageReportsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $reports = $request->applyFilters(DamageReport::query()->visibleTo($viewer))->with(DamageReport::RELATIONS);

        return DamageReportResource::collection($request->paginate($reports));
    }

    public function store(StoreDamageReportRequest $request, SaveDamageReport $reports, #[CurrentUser] User $user): JsonResponse
    {
        $report = $reports->create($user, $request->validated());

        return (new DamageReportResource($report->load(DamageReport::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): DamageReportResource
    {
        return new DamageReportResource(DamageReport::query()->visibleTo($viewer)->with(DamageReport::RELATIONS)->findOrFail($id));
    }

    public function decide(DecideDamageReportRequest $request, SaveDamageReport $reports, #[CurrentUser] User $user): DamageReportResource
    {
        $report = $reports->decide($user, $request->damageReport(), $request->validated());

        return new DamageReportResource($report->load(DamageReport::RELATIONS));
    }
}
