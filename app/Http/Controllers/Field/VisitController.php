<?php

namespace App\Http\Controllers\Field;

use App\Actions\DecideVisit;
use App\Enums\VisitVerification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Visits\DecideVisitRequest;
use App\Http\Requests\Visits\ListVisitsRequest;
use App\Http\Resources\VisitResource;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VisitController extends Controller
{
    /**
     * A map shows every point of its filters at once, up to this many.
     */
    public const int ON_THE_MAP = 5000;

    public function index(ListVisitsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $query = Visit::query()->visibleTo($viewer)->with(Visit::RELATIONS);

        return VisitResource::collection($request->paginate($request->applyFilters($query)));
    }

    public function map(ListVisitsRequest $request, #[CurrentUser] User $viewer): JsonResponse
    {
        $visits = $request->applyFilters(Visit::query()->visibleTo($viewer))
            ->select(['id', 'rep_id', 'visit_point_id', 'started_at', 'start_lat', 'start_lng', 'end_lat', 'end_lng', 'verification_status'])
            // Nothing to draw without it.
            ->whereNotNull('start_lat')
            ->with('visitPoint:id,lat,lng')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            // One more tells whether some were left out.
            ->limit(self::ON_THE_MAP + 1)
            ->get();

        return new JsonResponse([
            'truncated' => $visits->count() > self::ON_THE_MAP,
            'data' => $visits->take(self::ON_THE_MAP)->map(fn (Visit $visit): array => [
                'id' => $visit->id,
                'rep_id' => $visit->rep_id,
                'visit_point_id' => $visit->visit_point_id,
                'started_at' => $visit->started_at->toIso8601ZuluString(),
                'start' => ['lat' => $visit->start_lat, 'lng' => $visit->start_lng],
                'end' => $visit->end_lat === null ? null : ['lat' => $visit->end_lat, 'lng' => $visit->end_lng],
                'point' => ['lat' => $visit->visitPoint->lat, 'lng' => $visit->visitPoint->lng],
                'verification_status' => $visit->verification_status,
            ]),
        ]);
    }

    public function show(int $id, #[CurrentUser] User $viewer): VisitResource
    {
        return new VisitResource($this->visible($id, $viewer)->load(Visit::RELATIONS));
    }

    public function decide(DecideVisitRequest $request, int $id, #[CurrentUser] User $viewer, DecideVisit $decide): VisitResource
    {
        $data = $request->validated();
        $visit = $decide->handle($viewer, $this->visible($id, $viewer), VisitVerification::from($data['decision']), $data['reason'] ?? null);

        return new VisitResource($visit->load(Visit::RELATIONS));
    }

    private function visible(int $id, User $viewer): Visit
    {
        return Visit::query()->visibleTo($viewer)->findOrFail($id);
    }
}
