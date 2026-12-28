<?php

namespace App\Http\Controllers\Transfers;

use App\Actions\SaveWithdrawRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\WithdrawRequests\CancelWithdrawRequestRequest;
use App\Http\Requests\WithdrawRequests\ConfirmWithdrawRequestRequest;
use App\Http\Requests\WithdrawRequests\ListWithdrawRequestsRequest;
use App\Http\Requests\WithdrawRequests\StoreWithdrawRequestRequest;
use App\Http\Resources\BatchRefResource;
use App\Http\Resources\ItemRefResource;
use App\Http\Resources\WithdrawRequestResource;
use App\Models\User;
use App\Models\WithdrawRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WithdrawRequestController extends Controller
{
    public function index(ListWithdrawRequestsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $withdrawals = $request->applyFilters(WithdrawRequest::query()->visibleTo($viewer))->with(WithdrawRequest::RELATIONS);

        return WithdrawRequestResource::collection($request->paginate($withdrawals));
    }

    public function store(StoreWithdrawRequestRequest $request, SaveWithdrawRequest $withdrawals, #[CurrentUser] User $user): JsonResponse
    {
        $withdrawal = $withdrawals->create($user, $request->validated());

        return (new WithdrawRequestResource($withdrawal->load(WithdrawRequest::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): WithdrawRequestResource
    {
        return new WithdrawRequestResource(WithdrawRequest::query()->visibleTo($viewer)->with(WithdrawRequest::RELATIONS)->findOrFail($id));
    }

    public function cancel(int $id, CancelWithdrawRequestRequest $request, SaveWithdrawRequest $withdrawals, #[CurrentUser] User $user): WithdrawRequestResource
    {
        $withdrawal = $withdrawals->cancel($user, WithdrawRequest::query()->visibleTo($user)->findOrFail($id), $request->validated('reason'));

        return new WithdrawRequestResource($withdrawal->load(WithdrawRequest::RELATIONS));
    }

    public function confirmOnBehalf(ConfirmWithdrawRequestRequest $request, SaveWithdrawRequest $withdrawals, #[CurrentUser] User $user): JsonResponse
    {
        [$withdrawal, $differences] = $withdrawals->confirmOnBehalf($user, $request->withdrawRequest(), $request->actualQuantities());

        return new JsonResponse([
            'data' => new WithdrawRequestResource($withdrawal->load(WithdrawRequest::RELATIONS)),
            'discrepancies' => array_map(fn (array $difference): array => [
                'item' => new ItemRefResource($difference['line']->batch->item),
                'batch' => new BatchRefResource($difference['line']->batch),
                'rep_balance' => $difference['rep_balance'],
                'actual' => $difference['actual'],
                'difference' => $difference['actual'] - $difference['rep_balance'],
                'flag_id' => $difference['discrepancy']->flag_id,
            ], $differences),
        ]);
    }
}
