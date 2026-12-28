<?php

namespace App\Http\Controllers\Stock;

use App\Actions\SaveStockReceipt;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\ListStockReceiptsRequest;
use App\Http\Requests\Stock\ReverseStockReceiptRequest;
use App\Http\Requests\Stock\StoreStockReceiptRequest;
use App\Http\Resources\StockReceiptResource;
use App\Models\Location;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockReceiptController extends Controller
{
    public function index(ListStockReceiptsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $receipts = $request->applyFilters($this->visibleTo($viewer))->with(StockReceipt::RELATIONS);

        return StockReceiptResource::collection($request->paginate($receipts));
    }

    public function store(StoreStockReceiptRequest $request, SaveStockReceipt $receipts, #[CurrentUser] User $user): JsonResponse
    {
        $receipt = $receipts->create($user, $request->validated());

        return (new StockReceiptResource($receipt->load(StockReceipt::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): StockReceiptResource
    {
        return new StockReceiptResource($this->visibleTo($viewer)->with(StockReceipt::RELATIONS)->findOrFail($id));
    }

    public function reverse(int $id, ReverseStockReceiptRequest $request, SaveStockReceipt $receipts, #[CurrentUser] User $user): StockReceiptResource
    {
        $receipt = $receipts->reverse($user, $this->visibleTo($user)->findOrFail($id), $request->validated('reason'));

        return new StockReceiptResource($receipt->load(StockReceipt::RELATIONS));
    }

    /**
     * @return Builder<StockReceipt>
     */
    private function visibleTo(User $viewer): Builder
    {
        return StockReceipt::query()->whereIn('location_id', Location::query()->visibleTo($viewer)->select('id'));
    }
}
