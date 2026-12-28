<?php

namespace App\Http\Controllers\Security;

use App\Actions\SaveBlock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Security\LiftBlockRequest;
use App\Http\Requests\Security\ListBlocksRequest;
use App\Http\Requests\Security\StoreBlockRequest;
use App\Http\Resources\BlockResource;
use App\Models\Block;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BlockController extends Controller
{
    public function index(ListBlocksRequest $request): AnonymousResourceCollection
    {
        return BlockResource::collection($request->paginate($request->applyFilters(Block::query())->with(['createdBy', 'liftedBy'])));
    }

    public function store(StoreBlockRequest $request, #[CurrentUser] User $user, SaveBlock $saveBlock): JsonResponse
    {
        $block = $saveBlock->create($request->type(), $request->validated('value'), $request->validated('reason'), $user);

        return (new BlockResource($block))->response()->setStatusCode(201);
    }

    public function lift(LiftBlockRequest $request, Block $block, #[CurrentUser] User $user, SaveBlock $saveBlock): BlockResource
    {
        return new BlockResource($saveBlock->lift($block, $request->validated('reason'), $user));
    }
}
