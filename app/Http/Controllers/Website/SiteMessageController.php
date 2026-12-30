<?php

namespace App\Http\Controllers\Website;

use App\Actions\HandleSiteMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\HandleSiteMessageRequest;
use App\Http\Requests\Website\ListSiteMessagesRequest;
use App\Http\Resources\SiteMessageResource;
use App\Models\SiteMessage;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SiteMessageController extends Controller
{
    public function index(ListSiteMessagesRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        return SiteMessageResource::collection($request->paginate(
            $request->applyFilters(SiteMessage::query()->visibleTo($user))->with('handler'),
        ));
    }

    public function handle(int $id, HandleSiteMessageRequest $request, HandleSiteMessage $handleMessage, #[CurrentUser] User $user): SiteMessageResource
    {
        $message = SiteMessage::query()->visibleTo($user)->findOrFail($id);

        return new SiteMessageResource($handleMessage->handle($user, $message, $request->validated('note'))->load('handler'));
    }
}
