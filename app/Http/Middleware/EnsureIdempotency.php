<?php

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs a create request once per `Idempotency-Key` and user. Put it after the
 * authentication middleware on the routes whose contract lists the header.
 */
class EnsureIdempotency
{
    private const string HEADER = 'Idempotency-Key';

    private const int LOCK_SECONDS = 60;

    private const int WAIT_SECONDS = 10;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null) {
            return $next($request);
        }

        if (! Str::isUuid($key)) {
            throw ApiException::forField(ErrorCode::ValidationFailed, self::HEADER, __('validation.uuid', ['attribute' => self::HEADER]));
        }

        $userId = $request->user()?->getAuthIdentifier() ?? throw new AuthenticationException;
        $key = Str::lower($key);

        try {
            // A retry sent while the first attempt is still running waits for it.
            return Cache::lock("idempotency:{$userId}:{$key}", self::LOCK_SECONDS)
                ->block(self::WAIT_SECONDS, fn (): Response => $this->runOnce($request, $next, $userId, $key));
        } catch (LockTimeoutException) {
            throw new ApiException(ErrorCode::TooManyRequests, headers: ['Retry-After' => self::WAIT_SECONDS]);
        }
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    private function runOnce(Request $request, Closure $next, int $userId, string $key): Response
    {
        $fingerprint = $this->fingerprint($request);

        $first = IdempotencyKey::query()
            ->where(['user_id' => $userId, 'key' => $key])
            ->where('expires_at', '>', now())
            ->first();

        if ($first !== null) {
            if (! hash_equals($first->fingerprint, $fingerprint)) {
                throw ApiException::forField(ErrorCode::IdempotencyKeyReused, self::HEADER);
            }

            return JsonResponse::fromJsonString($first->response_body, $first->response_status, ['Idempotency-Replayed' => 'true']);
        }

        // One transaction, so a record never exists without its stored response.
        return DB::transaction(function () use ($request, $next, $userId, $key, $fingerprint): Response {
            $response = $next($request);

            // A failed attempt created nothing: the client may fix it and retry.
            if ($response->isSuccessful()) {
                IdempotencyKey::query()->updateOrCreate(['user_id' => $userId, 'key' => $key], [
                    'fingerprint' => $fingerprint,
                    'response_status' => $response->getStatusCode(),
                    'response_body' => (string) $response->getContent(),
                    'expires_at' => now()->addHours(IdempotencyKey::LIFETIME_HOURS),
                ]);
            }

            return $response;
        });
    }

    private function fingerprint(Request $request): string
    {
        return hash('sha256', implode('|', [
            $request->method(),
            $request->path(),
            json_encode($request->input(), JSON_THROW_ON_ERROR),
        ]));
    }
}
