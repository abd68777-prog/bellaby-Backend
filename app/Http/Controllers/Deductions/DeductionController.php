<?php

namespace App\Http\Controllers\Deductions;

use App\Actions\SaveDeduction;
use App\Actions\SaveTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Deductions\ListDeductionsRequest;
use App\Http\Requests\Deductions\ReverseDeductionRequest;
use App\Http\Requests\Deductions\StoreDeductionRequest;
use App\Http\Resources\DeductionResource;
use App\Models\Deduction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeductionController extends Controller
{
    public function index(ListDeductionsRequest $request): AnonymousResourceCollection
    {
        $deductions = $request->applyFilters(Deduction::query())->with(Deduction::RELATIONS);

        return DeductionResource::collection($request->paginate($deductions));
    }

    public function store(StoreDeductionRequest $request, SaveDeduction $deductions, SaveTask $tasks, #[CurrentUser] User $user): JsonResponse
    {
        $data = $request->validated();
        $deduction = isset($data['task_id']) ? $tasks->deduct($user, $data) : $deductions->create($user, $data);

        return (new DeductionResource($deduction->load(Deduction::RELATIONS)))->response()->setStatusCode(201);
    }

    public function reverse(Deduction $deduction, ReverseDeductionRequest $request, SaveDeduction $deductions, #[CurrentUser] User $user): DeductionResource
    {
        $reversal = $deductions->reverse($user, $deduction, $request->validated('reason'));

        // Not the 201 a new record would get.
        return new DeductionResource(Deduction::query()->with(Deduction::RELATIONS)->findOrFail($reversal->id));
    }
}
