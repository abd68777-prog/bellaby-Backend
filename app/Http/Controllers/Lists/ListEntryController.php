<?php

namespace App\Http\Controllers\Lists;

use App\Actions\SaveListEntry;
use App\Enums\ListKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lists\StoreListEntryRequest;
use App\Http\Requests\Lists\UpdateListEntryRequest;
use App\Http\Resources\ListEntryResource;
use App\Models\ListEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListEntryController extends Controller
{
    public function index(Request $request, ListKey $key): AnonymousResourceCollection
    {
        $entries = ListEntry::query()
            ->where('list_key', $key)
            ->unless($request->boolean('include_inactive'), fn ($query) => $query->where('is_active', true))
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return ListEntryResource::collection($entries);
    }

    public function store(StoreListEntryRequest $request, ListKey $key, SaveListEntry $saveListEntry): JsonResponse
    {
        $order = $request->validated('order');
        $entry = $saveListEntry->create($key, $request->validated('name'), $order === null ? null : (int) $order);

        return (new ListEntryResource($entry))->response()->setStatusCode(201);
    }

    public function update(UpdateListEntryRequest $request, ListKey $key, ListEntry $entry, SaveListEntry $saveListEntry): ListEntryResource
    {
        abort_unless($entry->list_key === $key, 404);

        return new ListEntryResource($saveListEntry->update($entry, $request->changes()));
    }
}
