<?php

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Enums\UserType;
use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces an operation's `x-permissions`: `permission:a,b` lets in whoever
 * holds any one of them.
 *
 * The keys describe web users. A representative holds almost none of them, yet
 * the contract opens some of these operations to the app, so the `rep` guard
 * on the route is what admits one, and the data scope is what limits them.
 */
class EnsurePermission
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        if ($user->type !== UserType::Rep && ! $user->canAny($permissions)) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        return $next($request);
    }
}
