<?php

namespace App\Http\Controllers\Transfers;

use App\Actions\SaveSampleRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\SampleRequests\CancelSampleRequestRequest;
use App\Http\Requests\SampleRequests\ListSampleRequestsRequest;
use App\Http\Requests\SampleRequests\RejectSampleRequestRequest;
use App\Http\Requests\SampleRequests\StoreSampleRequestRequest;
use App\Http\Resources\SampleRequestResource;
use App\Models\SampleRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SampleRequestController extends Controller
{
    public function index(ListSampleRequestsRequest $request, #[CurrentUser] User $viewer): AnonymousResourceCollection
    {
        $requests = $request->applyFilters(SampleRequest::query()->visibleTo($viewer))->with(SampleRequest::RELATIONS);

        return SampleRequestResource::collection($request->paginate($requests));
    }

    public function store(StoreSampleRequestRequest $request, SaveSampleRequest $samples, #[CurrentUser] User $user): JsonResponse
    {
        $sample = $samples->create($user, $request->validated());

        return (new SampleRequestResource($sample->load(SampleRequest::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $id, #[CurrentUser] User $viewer): SampleRequestResource
    {
        return new SampleRequestResource(SampleRequest::query()->visibleTo($viewer)->with(SampleRequest::RELATIONS)->findOrFail($id));
    }

    public function reject(int $id, RejectSampleRequestRequest $request, SaveSampleRequest $samples, #[CurrentUser] User $user): SampleRequestResource
    {
        $sample = $samples->reject($user, SampleRequest::query()->visibleTo($user)->findOrFail($id), $request->validated('reason'));

        return new SampleRequestResource($sample->load(SampleRequest::RELATIONS));
    }

    public function cancel(int $id, CancelSampleRequestRequest $request, SaveSampleRequest $samples, #[CurrentUser] User $user): SampleRequestResource
    {
        // Only who asked takes it back.
        $sample = SampleRequest::query()->where('requested_by', $user->id)->findOrFail($id);

        return new SampleRequestResource($samples->cancel($user, $sample, $request->validated('reason'))->load(SampleRequest::RELATIONS));
    }
}
