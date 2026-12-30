<?php

namespace App\Http\Controllers\Expenses;

use App\Actions\SaveExpenseCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\SaveExpenseCategoryRequest;
use App\Http\Resources\ExpenseCategoryResource;
use App\Models\ExpenseCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExpenseCategoryController extends Controller
{
    /**
     * With those that are not active, for them to be activated again.
     */
    public function index(): AnonymousResourceCollection
    {
        return ExpenseCategoryResource::collection(ExpenseCategory::query()->orderBy('id')->get());
    }

    public function store(SaveExpenseCategoryRequest $request, SaveExpenseCategory $saveExpenseCategory): JsonResponse
    {
        return (new ExpenseCategoryResource($saveExpenseCategory->create($request->validated('name'))))->response()->setStatusCode(201);
    }

    public function update(SaveExpenseCategoryRequest $request, int $id, SaveExpenseCategory $saveExpenseCategory): ExpenseCategoryResource
    {
        return new ExpenseCategoryResource($saveExpenseCategory->update($id, $request->changes()));
    }
}
