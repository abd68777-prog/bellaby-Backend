<?php

namespace App\Http\Controllers\Items;

use App\Actions\SaveItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListItemsRequest;
use App\Http\Requests\Items\SaveItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ItemController extends Controller
{
    public function index(ListItemsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $items = $request->applyFilters(Item::query())->with(ItemResource::relationsFor($viewer));

        return ItemResource::collection($request->paginate($items));
    }

    public function show(Item $item): ItemResource
    {
        return new ItemResource($item);
    }

    public function store(SaveItemRequest $request, SaveItem $saveItem, #[CurrentUser] User $user): JsonResponse
    {
        $item = $saveItem->create($user, $request->columns(), $request->validated('initial_price.amount'));

        return (new ItemResource($item))->response()->setStatusCode(201);
    }

    public function update(SaveItemRequest $request, Item $item, SaveItem $saveItem): ItemResource
    {
        return new ItemResource($saveItem->update($item, $request->columns()));
    }
}
