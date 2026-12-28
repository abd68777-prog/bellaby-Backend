<?php

namespace App\Http\Controllers\Items;

use App\Http\Controllers\Controller;
use App\Http\Requests\Batches\ListRecallsRequest;
use App\Http\Resources\RecallEventResource;
use App\Models\RecallEvent;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RecallController extends Controller
{
    public function index(ListRecallsRequest $request): AnonymousResourceCollection
    {
        $events = RecallEvent::query()->with(['batch', 'user', 'onBehalfOf']);

        if ($request->validated('batch_id') !== null) {
            $events->where('batch_id', $request->validated('batch_id'));
        }

        return RecallEventResource::collection($request->paginate($events));
    }
}
