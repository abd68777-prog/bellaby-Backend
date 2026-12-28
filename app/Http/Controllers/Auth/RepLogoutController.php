<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RepLogoutController extends Controller
{
    /**
     * Ends the session. The phone stays bound to the representative.
     */
    public function __invoke(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        // A signed-out phone gets no notifications.
        $token->device?->update(['push_token' => null]);
        $token->delete();

        return response()->noContent();
    }
}
