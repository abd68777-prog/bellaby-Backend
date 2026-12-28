<?php

namespace App\Http\Controllers\Items;

use App\Actions\SavePricePeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Items\StorePricePeriodRequest;
use App\Http\Resources\PricePeriodResource;
use App\Models\Item;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

class UnitCostController extends Controller
{
    public function index(Item $item): JsonResponse
    {
        $costs = $item->unitCosts()->with('creator')->orderByDesc('starts_on')->get();

        return new JsonResponse(['data' => PricePeriodResource::history($costs)]);
    }

    public function store(StorePricePeriodRequest $request, Item $item, SavePricePeriod $savePricePeriod, #[CurrentUser] User $user): JsonResponse
    {
        $cost = $savePricePeriod->unitCost($user, $item, $request->validated('amount'), $request->validated('starts_on'));

        return PricePeriodResource::of($cost)->response()->setStatusCode(201);
    }
}
