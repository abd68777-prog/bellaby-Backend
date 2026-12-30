<?php

namespace App\Http\Controllers\Settings;

use App\Actions\SaveKpiWeights;
use App\Enums\SystemRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ListKpiWeightsRequest;
use App\Http\Requests\Settings\UpdateKpiWeightsRequest;
use App\Http\Resources\KpiWeightSetResource;
use App\Models\KpiWeightSet;
use App\Support\BusinessCalendar;
use Illuminate\Http\JsonResponse;

class KpiWeightController extends Controller
{
    /**
     * Each role with its weights of the month, and the next ones to come.
     */
    public function index(ListKpiWeightsRequest $request, BusinessCalendar $calendar): JsonResponse
    {
        $month = $request->validated('month') ?? $calendar->currentMonth();
        $sets = KpiWeightSet::query()->whereIn('role_key', $request->roles())->orderBy('effective_month')->get()->groupBy('role_key');
        $rows = [];

        foreach ($request->roles() as $role) {
            $ofRole = $sets->get($role->value, collect());
            $inForce = $ofRole->last(fn (KpiWeightSet $set): bool => $set->effective_month <= $month);

            if ($inForce === null) {
                continue;
            }

            $scheduled = $ofRole->first(fn (KpiWeightSet $set): bool => $set->effective_month > max($month, $calendar->currentMonth()));

            $rows[] = [
                ...(new KpiWeightSetResource($inForce))->resolve($request),
                'role_name' => $role->label(),
                'scheduled' => $scheduled === null ? null : new KpiWeightSetResource($scheduled),
            ];
        }

        return new JsonResponse(['data' => $rows]);
    }

    public function update(UpdateKpiWeightsRequest $request, SaveKpiWeights $saveKpiWeights): JsonResponse
    {
        $set = $saveKpiWeights->handle(
            SystemRole::from($request->validated('role_key')),
            $request->validated('effective_month'),
            $request->weights(),
        );

        // Not a 201 when the month had no set of its own.
        return (new KpiWeightSetResource($set))->response()->setStatusCode(200);
    }
}
