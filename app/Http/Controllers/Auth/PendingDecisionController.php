<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ListPendingDecisionsRequest;
use App\Http\Resources\PendingDecisionResource;
use App\Models\User;
use App\Support\PendingDecisions\PendingDecisions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PendingDecisionController extends Controller
{
    public function index(ListPendingDecisionsRequest $request, #[CurrentUser] User $user, PendingDecisions $pendingDecisions): AnonymousResourceCollection
    {
        $decisions = $pendingDecisions->paginateFor($user, $request->kinds(), $request->perPage());

        return PendingDecisionResource::collection($decisions->appends($request->query()));
    }
}
