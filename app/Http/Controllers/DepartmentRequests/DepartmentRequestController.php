<?php

namespace App\Http\Controllers\DepartmentRequests;

use App\Actions\HandleDepartmentRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\DepartmentRequests\CompleteDepartmentRequestRequest;
use App\Http\Requests\DepartmentRequests\DecideDepartmentRequestRequest;
use App\Http\Requests\DepartmentRequests\ListDepartmentRequestsRequest;
use App\Http\Resources\DepartmentRequestResource;
use App\Models\DepartmentRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * They are made by `App\Actions\SavePeriodicReport`.
 */
class DepartmentRequestController extends Controller
{
    public function index(ListDepartmentRequestsRequest $request): AnonymousResourceCollection
    {
        $requests = $request->applyFilters(DepartmentRequest::query())->with('handler')->withCount('tasks');

        return DepartmentRequestResource::collection($request->paginate($requests));
    }

    public function show(int $id, #[CurrentUser] User $user): DepartmentRequestResource
    {
        return $this->resource($this->find($id, $user));
    }

    public function decide(int $id, DecideDepartmentRequestRequest $request, HandleDepartmentRequest $requests, #[CurrentUser] User $user): DepartmentRequestResource
    {
        return $this->resource($requests->decide($user, $this->find($id, $user), $request->validated()));
    }

    public function complete(int $id, CompleteDepartmentRequestRequest $request, HandleDepartmentRequest $requests, #[CurrentUser] User $user): DepartmentRequestResource
    {
        return $this->resource($requests->complete($user, $this->find($id, $user), $request->validated('reply')));
    }

    private function find(int $id, User $viewer): DepartmentRequest
    {
        return DepartmentRequest::query()->visibleTo($viewer)->findOrFail($id);
    }

    private function resource(DepartmentRequest $request): DepartmentRequestResource
    {
        return new DepartmentRequestResource($request->load(['handler', 'tasks.assignee'])->loadCount('tasks'));
    }
}
