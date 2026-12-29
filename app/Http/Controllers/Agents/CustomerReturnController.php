<?php

namespace App\Http\Controllers\Agents;

use App\Actions\SaveCustomerReturn;
use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerReturns\DecideCustomerReturnRequest;
use App\Http\Requests\CustomerReturns\ListCustomerReturnsRequest;
use App\Http\Requests\CustomerReturns\StoreCustomerReturnRequest;
use App\Http\Resources\CustomerReturnResource;
use App\Models\CustomerReturn;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerReturnController extends Controller
{
    public function index(ListCustomerReturnsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $returns = $request->applyFilters(CustomerReturn::query()->visibleTo($viewer))->with(CustomerReturn::RELATIONS);

        return CustomerReturnResource::collection($request->paginate($returns));
    }

    public function store(StoreCustomerReturnRequest $request, SaveCustomerReturn $returns): JsonResponse
    {
        $return = $returns->create($request->actor(), $request->validated());

        return (new CustomerReturnResource($return->load(CustomerReturn::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): CustomerReturnResource
    {
        return new CustomerReturnResource($this->find($id, $viewer)->load(CustomerReturn::RELATIONS));
    }

    public function decide(int $id, DecideCustomerReturnRequest $request, SaveCustomerReturn $returns, #[CurrentUser] User $user): CustomerReturnResource
    {
        $return = $returns->decide($user, $this->find($id, $user), $request->validated());

        return new CustomerReturnResource($return->load(CustomerReturn::RELATIONS));
    }

    private function find(int $id, User $viewer): CustomerReturn
    {
        return CustomerReturn::query()->visibleTo($viewer)->findOrFail($id);
    }
}
