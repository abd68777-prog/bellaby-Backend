<?php

namespace App\Http\Controllers\Transfers;

use App\Actions\SaveTransfer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfers\CancelTransferRequest;
use App\Http\Requests\Transfers\ListTransfersRequest;
use App\Http\Requests\Transfers\StoreTransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TransferController extends Controller
{
    public function index(ListTransfersRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $transfers = $request->applyFilters(Transfer::query()->visibleTo($viewer))->with(Transfer::RELATIONS);

        return TransferResource::collection($request->paginate($transfers));
    }

    public function store(StoreTransferRequest $request, SaveTransfer $transfers, #[CurrentUser] User $user): JsonResponse
    {
        $transfer = $transfers->create($user, $request->validated());

        return (new TransferResource($transfer->load(Transfer::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): TransferResource
    {
        return new TransferResource(Transfer::query()->visibleTo($viewer)->with(Transfer::RELATIONS)->findOrFail($id));
    }

    public function receive(int $id, SaveTransfer $transfers, #[CurrentUser] User $user): TransferResource
    {
        // Only the agent it was sent to confirms it, whoever else holds the permission.
        $transfer = Transfer::query()
            ->whereHas('toLocation', fn (Builder $place) => $place->whereIn('agent_id', array_filter([$user->agent_id])))
            ->findOrFail($id);

        return new TransferResource($transfers->receive($user, $transfer)->load(Transfer::RELATIONS));
    }

    public function cancel(int $id, CancelTransferRequest $request, SaveTransfer $transfers, #[CurrentUser] User $user): TransferResource
    {
        $transfer = $transfers->cancel($user, Transfer::query()->visibleTo($user)->findOrFail($id), $request->validated('reason'));

        return new TransferResource($transfer->load(Transfer::RELATIONS));
    }
}
