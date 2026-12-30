<?php

namespace App\Http\Controllers\Monitoring;

use App\Actions\HandleInvestigation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Investigations\CloseNoViolationRequest;
use App\Http\Requests\Investigations\CompleteStageRequest;
use App\Http\Requests\Investigations\DecideInvestigationRequest;
use App\Http\Requests\Investigations\ListInvestigationsRequest;
use App\Http\Requests\Investigations\StoreInvestigationRequest;
use App\Http\Requests\Investigations\SubmitForDecisionRequest;
use App\Http\Resources\InvestigationResource;
use App\Models\Investigation;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A file opened from a flag comes from `App\Actions\DecideFlag`.
 */
class InvestigationController extends Controller
{
    public function index(ListInvestigationsRequest $request): AnonymousResourceCollection
    {
        $investigations = $request->applyFilters(Investigation::query())
            ->with(Investigation::RELATIONS)
            ->withCount('accessLogs as access_count');

        return InvestigationResource::collection($request->paginate($investigations));
    }

    public function store(StoreInvestigationRequest $request, HandleInvestigation $investigations, #[CurrentUser] User $user): JsonResponse
    {
        $investigation = $investigations->open(
            $user,
            User::query()->findOrFail($request->validated('subject_user_id')),
            $request->validated('title'),
            $request->validated('description'),
        );

        return $this->resource($investigation)->response()->setStatusCode(201);
    }

    /**
     * Takes the file from the URL, as the `log-access` middleware needs it.
     */
    public function show(Investigation $investigation, #[CurrentUser] User $user): InvestigationResource
    {
        abort_if($investigation->isAbout($user), 404);

        return $this->resource($investigation);
    }

    public function completeStage(int $id, CompleteStageRequest $request, HandleInvestigation $investigations, #[CurrentUser] User $user): InvestigationResource
    {
        return $this->resource($investigations->completeStage($user, $this->find($id, $user), $request->validated()));
    }

    public function closeNoViolation(int $id, CloseNoViolationRequest $request, HandleInvestigation $investigations, #[CurrentUser] User $user): InvestigationResource
    {
        return $this->resource($investigations->closeNoViolation($user, $this->find($id, $user), $request->validated('reason')));
    }

    public function submitForDecision(int $id, SubmitForDecisionRequest $request, HandleInvestigation $investigations, #[CurrentUser] User $user): InvestigationResource
    {
        return $this->resource($investigations->submitForDecision($user, $this->find($id, $user), $request->validated()));
    }

    public function decide(int $id, DecideInvestigationRequest $request, HandleInvestigation $investigations, #[CurrentUser] User $user): InvestigationResource
    {
        return $this->resource($investigations->decide($user, $this->find($id, $user), $request->validated()));
    }

    private function find(int $id, User $viewer): Investigation
    {
        return Investigation::query()->visibleTo($viewer)->findOrFail($id);
    }

    private function resource(Investigation $investigation): InvestigationResource
    {
        return new InvestigationResource($investigation->load(Investigation::RELATIONS)->loadCount('accessLogs as access_count'));
    }
}
