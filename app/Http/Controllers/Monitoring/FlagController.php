<?php

namespace App\Http\Controllers\Monitoring;

use App\Actions\DecideFlag;
use App\Enums\FlagStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Flags\DecideFlagRequest;
use App\Http\Requests\Flags\ListFlagsRequest;
use App\Http\Requests\Flags\ListFlagSubjectsRequest;
use App\Http\Resources\FlagResource;
use App\Http\Resources\UserRefResource;
use App\Models\Flag;
use App\Models\User;
use App\Support\FlagRefs;
use App\Support\FlagSubjects;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * What the system flagged, for monitoring to look into. Whoever sees flags sees
 * all of them.
 */
class FlagController extends Controller
{
    public function __construct(private readonly FlagRefs $refs) {}

    public function index(ListFlagsRequest $request, FlagSubjects $subjects): AnonymousResourceCollection
    {
        $flags = $request->applyFilters(Flag::query())->with(Flag::RELATIONS);
        $page = $request->isBySubject()
            ? $subjects->paginate($flags, $request->type(), $request->perPage())->appends($request->query())
            : $request->paginate($flags);
        $refs = $this->refs->for($page->getCollection());

        return FlagResource::collection($page->through(fn (Flag $flag): FlagResource => new FlagResource($flag, $refs[$flag->id])));
    }

    public function subjects(ListFlagSubjectsRequest $request, FlagSubjects $subjects): JsonResponse
    {
        return new JsonResponse([
            'data' => $subjects->summary($request->statuses(), $request->type())->map(fn (array $row): array => [
                'user' => new UserRefResource($row['user']),
                'open_count' => $row['open_count'],
                'total_count' => $row['total_count'],
                'nearest_due_at' => $row['nearest_due_at']?->toIso8601ZuluString(),
            ]),
        ]);
    }

    public function show(int $id): FlagResource
    {
        return $this->resource(Flag::query()->findOrFail($id));
    }

    public function decide(DecideFlagRequest $request, int $id, #[CurrentUser] User $user, DecideFlag $decide): FlagResource
    {
        $data = $request->validated();
        $flag = $decide->handle(
            $user,
            Flag::query()->findOrFail($id),
            FlagStatus::from($data['decision']),
            $data['note'] ?? null,
            $data['investigation_title'] ?? null,
        );

        return $this->resource($flag);
    }

    private function resource(Flag $flag): FlagResource
    {
        $flag->load(Flag::RELATIONS);

        return new FlagResource($flag, $this->refs->for(collect([$flag]))[$flag->id]);
    }
}
