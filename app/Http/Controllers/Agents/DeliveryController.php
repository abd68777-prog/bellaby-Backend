<?php

namespace App\Http\Controllers\Agents;

use App\Actions\SaveDelivery;
use App\Http\Controllers\Controller;
use App\Http\Requests\Deliveries\ApprovalRequest;
use App\Http\Requests\Deliveries\DecideDeliveryRequest;
use App\Http\Requests\Deliveries\ListDeliveriesRequest;
use App\Http\Requests\Deliveries\ReferDisputeRequest;
use App\Http\Requests\Deliveries\StoreDeliveryRequest;
use App\Http\Resources\BatchRefResource;
use App\Http\Resources\DeliveryResource;
use App\Http\Resources\ItemRefResource;
use App\Models\Batch;
use App\Models\Delivery;
use App\Models\User;
use App\Support\Stock\Balances;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class DeliveryController extends Controller
{
    public function index(ListDeliveriesRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $deliveries = $request->applyFilters(Delivery::query()->visibleTo($viewer))->with(Delivery::RELATIONS);

        return DeliveryResource::collection($request->paginate($deliveries));
    }

    public function store(StoreDeliveryRequest $request, SaveDelivery $deliveries): JsonResponse
    {
        $delivery = $deliveries->create($request->actor(), $request->validated());

        return (new DeliveryResource($delivery->load(Delivery::RELATIONS)))->response()->setStatusCode(201);
    }

    /**
     * What saving would give, without saving or holding anything.
     */
    public function preview(StoreDeliveryRequest $request, SaveDelivery $deliveries): JsonResponse
    {
        /** @var array<int, array{item_id: int|string, batch_id: int|string, quantity: int|string}> $lines */
        $lines = $request->validated('lines');
        $batches = Batch::query()->with('item.currentPrice')->findMany(array_column($lines, 'batch_id'))->keyBy('id');
        $available = DB::query()
            ->fromSub(Balances::query(), 's')
            ->join('locations', 'locations.id', 's.location_id')
            ->where('locations.agent_id', $request->actor()->agent_id)
            ->whereIn('s.batch_id', $batches->keys())
            ->pluck('s.quantity', 's.batch_id');
        $priced = $deliveries->priced($lines, $batches);

        return new JsonResponse(['data' => [
            'lines' => array_map(fn (array $line): array => [
                'item' => new ItemRefResource($line['batch']->item),
                'batch' => new BatchRefResource($line['batch']),
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'line_value' => $line['line_value'],
                'available' => (int) $available->get($line['batch']->id, 0),
            ], $priced),
            'estimated_value' => $deliveries->total($priced),
        ]]);
    }

    public function show(int $id, #[CurrentUser] User $viewer): DeliveryResource
    {
        return new DeliveryResource($this->find($id, $viewer)->load(Delivery::RELATIONS));
    }

    public function collect(int $id, SaveDelivery $deliveries, #[CurrentUser] User $user): DeliveryResource
    {
        $delivery = $deliveries->collect($this->find($id, $user));

        return new DeliveryResource($delivery->load(Delivery::RELATIONS));
    }

    public function requestApproval(int $id, ApprovalRequest $request, SaveDelivery $deliveries, #[CurrentUser] User $user): DeliveryResource
    {
        $delivery = $deliveries->requestApproval($user, $this->find($id, $user), $request->validated());

        return new DeliveryResource($delivery->load(Delivery::RELATIONS));
    }

    public function decide(int $id, DecideDeliveryRequest $request, SaveDelivery $deliveries, #[CurrentUser] User $user): DeliveryResource
    {
        $delivery = $deliveries->decide($user, $this->find($id, $user), $request->validated());

        return new DeliveryResource($delivery->load(Delivery::RELATIONS));
    }

    public function referDispute(int $id, ReferDisputeRequest $request, SaveDelivery $deliveries, #[CurrentUser] User $user): JsonResponse
    {
        $dispute = $deliveries->refer($user, $this->find($id, $user), $request->validated('note'));

        return new JsonResponse(['data' => ['dispute_id' => $dispute->id]]);
    }

    private function find(int $id, User $viewer): Delivery
    {
        return Delivery::query()->visibleTo($viewer)->findOrFail($id);
    }
}
