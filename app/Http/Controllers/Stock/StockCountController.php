<?php

namespace App\Http\Controllers\Stock;

use App\Actions\SaveStockCount;
use App\Http\Controllers\Controller;
use App\Http\Requests\StockCounts\ListStockCountsRequest;
use App\Http\Requests\StockCounts\SaveStockCountLineRequest;
use App\Http\Requests\StockCounts\StockCountReasonRequest;
use App\Http\Requests\StockCounts\StoreStockCountRequest;
use App\Http\Resources\StockCountLineResource;
use App\Http\Resources\StockCountResource;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockCountController extends Controller
{
    public function index(ListStockCountsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $counts = $request->applyFilters(StockCount::query()->visibleTo($viewer))->with(StockCount::RELATIONS)->withLineCounts();

        return StockCountResource::collection($request->paginate($counts));
    }

    public function store(StoreStockCountRequest $request, SaveStockCount $counts, #[CurrentUser] User $user): JsonResponse
    {
        return $this->whole($counts->create($user, $request->validated()))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): StockCountResource
    {
        return $this->whole($this->find($id, $viewer));
    }

    public function storeLine(int $id, SaveStockCountLineRequest $request, SaveStockCount $counts, #[CurrentUser] User $user): JsonResponse
    {
        $line = $counts->saveLine($user, $this->find($id, $user), $request->batch(), $request->integer('actual_qty'));

        return (new StockCountLineResource($line->load(['batch.item', 'counter'])))->response()->setStatusCode(201);
    }

    public function submit(int $id, SaveStockCount $counts, #[CurrentUser] User $user): StockCountResource
    {
        return $this->whole($counts->submit($user, $this->find($id, $user)));
    }

    public function approve(int $id, SaveStockCount $counts, #[CurrentUser] User $user): StockCountResource
    {
        return $this->whole($counts->approve($user, $this->find($id, $user)));
    }

    public function sendBack(int $id, StockCountReasonRequest $request, SaveStockCount $counts, #[CurrentUser] User $user): StockCountResource
    {
        return $this->whole($counts->sendBack($user, $this->find($id, $user), $request->validated('reason')));
    }

    public function cancel(int $id, StockCountReasonRequest $request, SaveStockCount $counts, #[CurrentUser] User $user): StockCountResource
    {
        return $this->whole($counts->cancel($user, $this->find($id, $user), $request->validated('reason')));
    }

    private function find(int $id, User $viewer): StockCount
    {
        return StockCount::query()->visibleTo($viewer)->findOrFail($id);
    }

    /**
     * One count with its lines.
     */
    private function whole(StockCount $count): StockCountResource
    {
        return new StockCountResource(StockCount::query()
            ->with([...StockCount::RELATIONS, ...StockCount::LINE_RELATIONS])
            ->withLineCounts()
            ->findOrFail($count->id));
    }
}
