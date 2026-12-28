<?php

namespace App\Http\Controllers\Agents;

use App\Actions\SaveAgent;
use App\Enums\BatchStatus;
use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\ListAgentsRequest;
use App\Http\Requests\Agents\SaveAgentRequest;
use App\Http\Resources\AgentResource;
use App\Http\Resources\TransferResource;
use App\Models\Agent;
use App\Models\Transfer;
use App\Models\User;
use App\Support\Money;
use App\Support\Stock\Balances;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AgentController extends Controller
{
    private const int LATEST = 5;

    public function index(ListAgentsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        return AgentResource::collection($request->paginate($request->applyFilters($this->visibleTo($viewer))));
    }

    public function store(SaveAgentRequest $request, SaveAgent $agents): JsonResponse
    {
        $agent = $agents->create($request->validated());

        return (new AgentResource($this->loaded($agent->id)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): AgentResource
    {
        return new AgentResource($this->visibleTo($viewer)->findOrFail($id));
    }

    public function update(int $id, SaveAgentRequest $request, SaveAgent $agents, #[CurrentUser] User $user): AgentResource
    {
        $agent = $agents->update($this->visibleTo($user)->findOrFail($id), $request->validated());

        return new AgentResource($this->loaded($agent->id));
    }

    /**
     * The counts of each tab of the agent's page, with its newest rows.
     */
    public function overview(int $id, #[CurrentUser] User $viewer): JsonResponse
    {
        $agent = $this->visibleTo($viewer)->findOrFail($id);
        $transfers = Transfer::query()->where('to_location_id', $agent->location?->id);

        return new JsonResponse(['data' => [
            'agent' => new AgentResource($agent),
            'transfers' => [
                'in_transit_count' => (clone $transfers)->where('status', TransferStatus::InTransit)->count(),
                'latest' => TransferResource::collection($transfers->with(Transfer::RELATIONS)->latest('created_at')->latest('id')->limit(self::LATEST)->get()),
            ],
            'balance' => $this->balanceSummary($agent),
            // Deliveries and returns come with BE-30 to BE-32.
            'deliveries' => ['month_count' => 0, 'latest' => []],
            'receivables' => ['due_value' => Money::of(0), 'overdue_value' => Money::of(0), 'collection_rate_pct' => 0],
            'returns' => ['customer_returns_pending' => 0, 'agent_returns_pending' => 0],
        ]]);
    }

    /**
     * The lines of the balance tab, as `GET /stock/balances` lists them.
     *
     * @return array{lines_count: int, total_quantity: int, suspended_quantity: int}
     */
    private function balanceSummary(Agent $agent): array
    {
        $sums = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('batches as batch', 'batch.id', 's.batch_id')
            ->where('s.location_id', $agent->location?->id)
            ->where(fn ($any) => $any->where('s.quantity', '!=', 0)->orWhere('s.in_transit_out', '!=', 0)->orWhere('s.held_for_damage', '!=', 0))
            ->selectRaw('COUNT(*) AS line_count, COALESCE(SUM(s.quantity), 0) AS total')
            ->selectRaw('COALESCE(SUM(IF(batch.status = ?, s.quantity, 0)), 0) AS suspended', [BatchStatus::Suspended->value])
            ->first();

        return [
            'lines_count' => (int) $sums?->line_count,
            'total_quantity' => (int) $sums?->total,
            'suspended_quantity' => (int) $sums?->suspended,
        ];
    }

    private function loaded(int $id): Agent
    {
        return Agent::query()->withStockTotal()->with(Agent::RELATIONS)->findOrFail($id);
    }

    /**
     * @return Builder<Agent>
     */
    private function visibleTo(User $viewer): Builder
    {
        return Agent::query()->visibleTo($viewer)->withStockTotal()->with(Agent::RELATIONS);
    }
}
