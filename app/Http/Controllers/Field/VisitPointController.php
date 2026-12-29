<?php

namespace App\Http\Controllers\Field;

use App\Actions\SaveVisitPoint;
use App\Http\Controllers\Controller;
use App\Http\Requests\VisitPoints\ListVisitPointsRequest;
use App\Http\Requests\VisitPoints\MergeVisitPointsRequest;
use App\Http\Requests\VisitPoints\ReactivateVisitPointRequest;
use App\Http\Requests\VisitPoints\RejectPointsVisitsRequest;
use App\Http\Requests\VisitPoints\RejectVisitsRequest;
use App\Http\Requests\VisitPoints\UpdateVisitPointRequest;
use App\Http\Resources\VisitPointResource;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPoint;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VisitPointController extends Controller
{
    public function index(ListVisitPointsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $points = $request->applyFilters(VisitPoint::query()->visibleTo($viewer))->withDetails($viewer);

        return VisitPointResource::collection($request->paginate($points));
    }

    public function show(int $id, #[CurrentUser] User $viewer): VisitPointResource
    {
        $point = $this->loaded($id, $viewer);
        $point->setAttribute('reps_summary', $this->repsOf($point));

        return new VisitPointResource($point);
    }

    public function update(UpdateVisitPointRequest $request, SaveVisitPoint $points, #[CurrentUser] User $user): VisitPointResource
    {
        $point = $points->update($request->visitPoint(), $request->validated());

        return new VisitPointResource($this->loaded($point->id, $user));
    }

    public function merge(MergeVisitPointsRequest $request, SaveVisitPoint $points, #[CurrentUser] User $user): VisitPointResource
    {
        $keep = $points->merge($user, $request->integer('keep_id'), $request->integer('merge_id'), $request->validated('note'));

        return new VisitPointResource($this->loaded($keep->id, $user));
    }

    public function rejectVisits(int $id, RejectVisitsRequest $request, SaveVisitPoint $points, #[CurrentUser] User $user): JsonResponse
    {
        $point = VisitPoint::query()->visibleTo($user)->findOrFail($id);
        $rejected = $points->rejectVisits($user, [$point->id], $request->string('reason')->toString());

        return new JsonResponse(['rejected_count' => $rejected[$point->id]]);
    }

    public function rejectVisitsOfPoints(RejectPointsVisitsRequest $request, SaveVisitPoint $points, #[CurrentUser] User $user): JsonResponse
    {
        $rejected = $points->rejectVisits($user, $request->pointIds(), $request->string('reason')->toString());

        return new JsonResponse(['data' => array_map(
            fn (int $id): array => ['visit_point_id' => $id, 'rejected_count' => $rejected[$id]],
            $request->pointIds(),
        )]);
    }

    public function reactivate(int $id, ReactivateVisitPointRequest $request, SaveVisitPoint $points, #[CurrentUser] User $user): VisitPointResource
    {
        $point = $points->reactivate(VisitPoint::query()->visibleTo($user)->findOrFail($id), $request->string('reason')->toString());

        return new VisitPointResource($this->loaded($point->id, $user));
    }

    private function loaded(int $id, User $viewer): VisitPoint
    {
        return VisitPoint::query()->visibleTo($viewer)->withDetails($viewer)->findOrFail($id);
    }

    /**
     * Who visited the point, the latest first.
     *
     * @return list<array{rep: User, visits_count: int, last_visit_at: CarbonImmutable}>
     */
    private function repsOf(VisitPoint $point): array
    {
        $rows = Visit::query()->counted()
            ->where('visit_point_id', $point->id)
            ->groupBy('rep_id')
            ->selectRaw('rep_id, COUNT(*) AS visits_count, MAX(started_at) AS last_visit_at')
            ->orderByDesc('last_visit_at')
            ->toBase()
            ->get();
        $reps = User::query()->findMany($rows->pluck('rep_id'))->keyBy('id');

        return array_values($rows->map(fn (object $row): array => [
            'rep' => $reps[$row->rep_id],
            'visits_count' => (int) $row->visits_count,
            'last_visit_at' => CarbonImmutable::parse($row->last_visit_at),
        ])->all());
    }
}
