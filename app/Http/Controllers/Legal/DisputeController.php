<?php

namespace App\Http\Controllers\Legal;

use App\Actions\HandleDispute;
use App\Http\Controllers\Controller;
use App\Http\Requests\Disputes\CloseResolvedRequest;
use App\Http\Requests\Disputes\CompleteStageRequest;
use App\Http\Requests\Disputes\DecideDisputeRequest;
use App\Http\Requests\Disputes\ExecuteDecisionRequest;
use App\Http\Requests\Disputes\ListDisputesRequest;
use App\Http\Requests\Disputes\RecommendRequest;
use App\Http\Requests\Disputes\StoreDisputeRequest;
use App\Http\Resources\DisputeResource;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A file opened by referring a debt comes from `App\Actions\SaveDelivery`.
 */
class DisputeController extends Controller
{
    public function index(ListDisputesRequest $request): AnonymousResourceCollection
    {
        return DisputeResource::collection($request->paginate($request->applyFilters(Dispute::query())->with(Dispute::RELATIONS)));
    }

    public function store(StoreDisputeRequest $request, HandleDispute $disputes, #[CurrentUser] User $user): JsonResponse
    {
        return $this->resource($disputes->open($user, $request->validated()))->response()->setStatusCode(201);
    }

    /**
     * Takes the file from the URL, as the `log-access` middleware needs it.
     */
    public function show(Dispute $dispute): DisputeResource
    {
        return $this->resource($dispute);
    }

    public function completeStage(int $id, CompleteStageRequest $request, HandleDispute $disputes, #[CurrentUser] User $user): DisputeResource
    {
        return $this->resource($disputes->completeStage($user, Dispute::query()->findOrFail($id), $request->validated()));
    }

    public function recommend(int $id, RecommendRequest $request, HandleDispute $disputes, #[CurrentUser] User $user): DisputeResource
    {
        return $this->resource($disputes->recommend($user, Dispute::query()->findOrFail($id), $request->validated('recommendation')));
    }

    public function decide(int $id, DecideDisputeRequest $request, HandleDispute $disputes, #[CurrentUser] User $user): DisputeResource
    {
        return $this->resource($disputes->decide($user, Dispute::query()->findOrFail($id), $request->validated()));
    }

    public function execute(int $id, ExecuteDecisionRequest $request, HandleDispute $disputes, #[CurrentUser] User $user): DisputeResource
    {
        return $this->resource($disputes->execute($user, Dispute::query()->findOrFail($id), $request->validated('summary')));
    }

    public function closeResolved(int $id, CloseResolvedRequest $request, HandleDispute $disputes, #[CurrentUser] User $user): DisputeResource
    {
        return $this->resource($disputes->closeResolved($user, Dispute::query()->findOrFail($id), $request->validated('reason')));
    }

    private function resource(Dispute $dispute): DisputeResource
    {
        return new DisputeResource($dispute->load(Dispute::RELATIONS));
    }
}
