<?php

namespace App\Http\Controllers\Agents;

use App\Actions\SaveAgentReturn;
use App\Http\Controllers\Controller;
use App\Http\Requests\AgentReturns\DecideAgentReturnRequest;
use App\Http\Requests\AgentReturns\ListAgentReturnsRequest;
use App\Http\Requests\AgentReturns\ReceiveAgentReturnRequest;
use App\Http\Requests\AgentReturns\StoreAgentReturnRequest;
use App\Http\Resources\AgentReturnResource;
use App\Models\AgentReturn;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AgentReturnController extends Controller
{
    public function index(ListAgentReturnsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $returns = $request->applyFilters(AgentReturn::query()->visibleTo($viewer))->with(AgentReturn::RELATIONS);

        return AgentReturnResource::collection($request->paginate($returns));
    }

    public function store(StoreAgentReturnRequest $request, SaveAgentReturn $returns): JsonResponse
    {
        $return = $returns->create($request->actor(), $request->agentId(), $request->validated());

        return (new AgentReturnResource($return->load(AgentReturn::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): AgentReturnResource
    {
        return new AgentReturnResource($this->find($id, $viewer)->load(AgentReturn::RELATIONS));
    }

    public function decide(int $id, DecideAgentReturnRequest $request, SaveAgentReturn $returns, #[CurrentUser] User $user): AgentReturnResource
    {
        $return = $returns->decide($user, $this->find($id, $user), $request->decision());

        return new AgentReturnResource($return->load(AgentReturn::RELATIONS));
    }

    public function receive(ReceiveAgentReturnRequest $request, SaveAgentReturn $returns, #[CurrentUser] User $user): AgentReturnResource
    {
        $return = $returns->receive($user, $request->agentReturn(), $request->arrived());

        return new AgentReturnResource($return->load(AgentReturn::RELATIONS));
    }

    private function find(int $id, User $viewer): AgentReturn
    {
        return AgentReturn::query()->visibleTo($viewer)->findOrFail($id);
    }
}
