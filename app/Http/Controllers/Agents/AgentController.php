<?php

namespace App\Http\Controllers\Agents;

use App\Actions\SaveAgent;
use App\Enums\AgentReturnStatus;
use App\Enums\BatchStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ReturnStatus;
use App\Enums\TransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\ListAgentsRequest;
use App\Http\Requests\Agents\SaveAgentRequest;
use App\Http\Resources\AgentResource;
use App\Http\Resources\DeliveryResource;
use App\Http\Resources\TransferResource;
use App\Models\Agent;
use App\Models\AgentReturn;
use App\Models\CustomerReturn;
use App\Models\Delivery;
use App\Models\Transfer;
use App\Models\User;
use App\Support\BusinessCalendar;
use App\Support\Money;
use App\Support\Receivables;
use App\Support\Stock\Balances;
use Carbon\CarbonImmutable;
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
    public function overview(int $id, Receivables $receivables, #[CurrentUser] User $viewer): JsonResponse
    {
        $agent = $this->visibleTo($viewer)->findOrFail($id);
        $transfers = Transfer::query()->where('to_location_id', $agent->location?->id);
        $deliveries = Delivery::query()->where('deliveries.agent_id', $agent->id);
        $calendar = app(BusinessCalendar::class);
        $first = CarbonImmutable::parse($calendar->currentMonth().'-01');
        $owed = $receivables->byAgent(clone $deliveries, $first->toDateString(), $first->endOfMonth()->toDateString())[$agent->id] ?? null;

        return new JsonResponse(['data' => [
            'agent' => new AgentResource($agent),
            'transfers' => [
                'in_transit_count' => (clone $transfers)->where('status', TransferStatus::InTransit)->count(),
                'latest' => TransferResource::collection($transfers->with(Transfer::RELATIONS)->latest('created_at')->latest('id')->limit(self::LATEST)->get()),
            ],
            'balance' => $this->balanceSummary($agent),
            'deliveries' => [
                'month_count' => (clone $deliveries)->where('status', '!=', DeliveryStatus::Cancelled)->where('delivered_at', '>=', $calendar->startOfMonth($calendar->currentMonth()))->count(),
                'latest' => DeliveryResource::collection($deliveries->with(Delivery::RELATIONS)->latest('delivered_at')->latest('id')->limit(self::LATEST)->get()),
            ],
            'receivables' => [
                'due_value' => $owed['due_value'] ?? Money::of(0),
                'overdue_value' => $owed['overdue_value'] ?? Money::of(0),
                'collection_rate_pct' => $owed === null ? 0 : $receivables->rate($owed['paid_value'], $owed['due_value']),
            ],
            'returns' => [
                'customer_returns_pending' => CustomerReturn::query()->where('status', ReturnStatus::Pending)->whereRelation('line.delivery', 'agent_id', $agent->id)->count(),
                'agent_returns_pending' => AgentReturn::query()->where(['agent_id' => $agent->id, 'status' => AgentReturnStatus::Pending])->count(),
            ],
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
        return Agent::query()->withStockTotal()->withSalesTotals()->with(Agent::RELATIONS)->findOrFail($id);
    }

    /**
     * @return Builder<Agent>
     */
    private function visibleTo(User $viewer): Builder
    {
        return Agent::query()->visibleTo($viewer)->withStockTotal()->withSalesTotals()->with(Agent::RELATIONS);
    }
}
