<?php

namespace App\Http\Controllers\Plans;

use App\Actions\SavePlan;
use App\Enums\Department;
use App\Http\Controllers\Controller;
use App\Http\Requests\Plans\DecidePlanRevisionRequest;
use App\Http\Requests\Plans\RevisePlanRequest;
use App\Http\Resources\MonthlyPlanResource;
use App\Models\MonthlyPlan;
use App\Models\PlanRow;
use App\Models\PlanTarget;
use App\Models\PlanVersion;
use App\Models\User;
use App\Support\Dashboards\MonthStatus;
use App\Support\Plans\PlanActuals;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * The monthly plan of a department, its revisions and what was achieved of it.
 */
class PlanController extends Controller
{
    public function __construct(private readonly PlanActuals $actuals, private readonly MonthStatus $months) {}

    public function show(Department $department, string $month, #[CurrentUser] User $user): MonthlyPlanResource
    {
        abort_unless(MonthlyPlan::isVisibleTo($user, $department), 403);

        return $this->describe($this->find($department, $month));
    }

    public function revise(Department $department, string $month, RevisePlanRequest $request, SavePlan $plans, #[CurrentUser] User $user): JsonResponse
    {
        $plan = $this->find($department, $month);
        $plans->requestRevision($user, $plan, $request->targets(), $request->validated('reason'));

        return $this->describe($plan)->response()->setStatusCode(201);
    }

    public function decide(Department $department, string $month, int $id, DecidePlanRevisionRequest $request, SavePlan $plans, #[CurrentUser] User $user): MonthlyPlanResource
    {
        $plan = $this->find($department, $month);
        // The plan as it was first approved is no revision.
        $revision = PlanVersion::query()->whereBelongsTo($plan, 'plan')->whereNotNull('requested_by')->with('plan')->findOrFail($id);
        $plans->decide($user, $revision, $request->validated());

        return $this->describe($plan);
    }

    private function find(Department $department, string $month): MonthlyPlan
    {
        return MonthlyPlan::findFor($department, $month) ?? abort(404);
    }

    private function describe(MonthlyPlan $plan): MonthlyPlanResource
    {
        $plan->load(MonthlyPlan::RELATIONS);
        // Without repeating a row that a revision keeps.
        $rows = $plan->current->standingTargets->concat($plan->pendingRevision->targets ?? [])->map(fn (PlanTarget $target): PlanRow => $target->row)->unique('id');

        return new MonthlyPlanResource($plan, $this->actuals->of(new Collection($rows->values()->all()), $plan->month), $this->months->of($plan->month));
    }
}
