<?php

namespace App\Http\Controllers\Items;

use App\Actions\SavePricePeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Items\StorePricePeriodRequest;
use App\Http\Resources\PricePeriodResource;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ItemPriceController extends Controller
{
    public function index(Item $item): JsonResponse
    {
        $prices = $item->prices()->with('creator')->orderByDesc('starts_on')->get();

        return new JsonResponse(['data' => PricePeriodResource::history($prices)]);
    }

    public function store(StorePricePeriodRequest $request, Item $item, SavePricePeriod $savePricePeriod, #[CurrentUser] User $user): JsonResponse
    {
        $price = $savePricePeriod->price($user, $item, $request->validated('amount'), $request->validated('starts_on'));

        return PricePeriodResource::of($price)->response()->setStatusCode(201);
    }

    public function destroy(Item $item, ItemPrice $price, SavePricePeriod $savePricePeriod): Response
    {
        abort_unless($price->item_id === $item->id, 404);

        $savePricePeriod->cancel($price);

        return response()->noContent();
    }
}
