<?php

namespace App\Http\Controllers\Leaves;

use App\Actions\SaveLeave;
use App\Http\Controllers\Controller;
use App\Http\Requests\Leaves\DecideLeaveRequest;
use App\Http\Requests\Leaves\ListLeavesRequest;
use App\Http\Requests\Leaves\StoreLeaveRequest;
use App\Http\Resources\LeaveResource;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveController extends Controller
{
    public function index(ListLeavesRequest $request): AnonymousResourceCollection
    {
        $leaves = $request->applyFilters(Leave::query())->withAbsenceFlags()->with(Leave::RELATIONS);

        return LeaveResource::collection($request->paginate($leaves));
    }

    public function store(StoreLeaveRequest $request, SaveLeave $leaves): JsonResponse
    {
        $leave = $leaves->create($request->actor(), $request->validated());

        return (new LeaveResource($leave->load(Leave::RELATIONS)))->response()->setStatusCode(201);
    }

    public function cancel(int $id, SaveLeave $leaves, #[CurrentUser] User $user): LeaveResource
    {
        $leave = $leaves->cancel(Leave::query()->where('user_id', $user->id)->findOrFail($id));

        return new LeaveResource($leave->load(Leave::RELATIONS));
    }

    public function decide(int $id, DecideLeaveRequest $request, SaveLeave $leaves, #[CurrentUser] User $user): LeaveResource
    {
        // Their own is found too, to be refused as such.
        $leave = Leave::query()
            ->where(fn (Builder $either) => $either
                ->where(fn (Builder $theirs) => $theirs->decidableBy($user))
                ->orWhere('user_id', $user->id))
            ->findOrFail($id);

        return new LeaveResource($leaves->decide($user, $leave, $request->validated())->load(Leave::RELATIONS));
    }
}
