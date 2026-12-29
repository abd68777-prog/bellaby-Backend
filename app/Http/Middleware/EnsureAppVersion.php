<?php

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Support\AppRelease;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a representative whose app is older than the oldest version served.
 * The app names its version in `X-App-Version` on every request; without it,
 * the one the device named last counts.
 */
class EnsureAppVersion
{
    public const string HEADER = 'X-App-Version';

    /**
     * An old app still hands in what waits on the phone, and asks what to
     * download.
     */
    private const array ALWAYS_SERVED = ['api/v1/mobile/config', 'api/v1/mobile/sync/push', 'api/v1/uploads'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $device = $this->device();

        if ($device === null) {
            return $next($request);
        }

        $version = $this->versionOf($request, $device);

        if (! $request->is(...self::ALWAYS_SERVED) && ! AppRelease::isSupported($version)) {
            throw new ApiException(ErrorCode::AppUpdateRequired);
        }

        return $next($request);
    }

    /**
     * The phone behind the token of a representative's request. Only a route
     * that asks for one has signed them in by now.
     */
    private function device(): ?Device
    {
        $guard = Auth::guard('rep');
        $user = $guard->hasUser() ? $guard->user() : null;
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token instanceof PersonalAccessToken ? $token->device : null;
    }

    /**
     * Keeps the version the app names on its device, so that an update is known
     * without signing in again.
     */
    private function versionOf(Request $request, Device $device): string
    {
        $named = (string) $request->header(self::HEADER);

        if (preg_match(AppRelease::VERSION_PATTERN, $named) === 1) {
            if ($named !== $device->app_version) {
                $device->update(['app_version' => $named]);
            }

            return $named;
        }

        $kept = (string) $device->app_version;

        return preg_match(AppRelease::VERSION_PATTERN, $kept) === 1 ? $kept : '0.0.0';
    }
}
