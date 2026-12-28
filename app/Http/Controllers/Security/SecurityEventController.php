<?php

namespace App\Http\Controllers\Security;

use App\Actions\HandleSecurityEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Security\HandleSecurityEventRequest;
use App\Http\Requests\Security\ListSecurityEventsRequest;
use App\Http\Resources\SecurityEventResource;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SecurityEventController extends Controller
{
    public function index(ListSecurityEventsRequest $request): AnonymousResourceCollection
    {
        return SecurityEventResource::collection($request->paginate($request->applyFilters(SecurityEvent::query())->with('handledBy')));
    }

    public function handle(
        HandleSecurityEventRequest $request,
        SecurityEvent $securityEvent,
        #[CurrentUser] User $user,
        HandleSecurityEvent $handleSecurityEvent,
    ): SecurityEventResource {
        return new SecurityEventResource($handleSecurityEvent->handle($securityEvent, $request->action(), $request->validated('note'), $user));
    }
}
