<?php

namespace App\Http\Middleware;

use App\Models\AccessLog;
use App\Models\Concerns\Confidential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs each view of the confidential file in the URL. The file is sent only
 * once its view is stored.
 */
class LogConfidentialAccess
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->isSuccessful()) {
            return $response;
        }

        $file = Arr::first($request->route()->parameters(), fn (mixed $parameter): bool => $parameter instanceof Confidential)
            ?? throw new LogicException('The controller must receive its Confidential model from the URL.');

        AccessLog::query()->create([
            'user_id' => $request->user()->id,
            'entity_type' => $file->confidentialEntity(),
            'entity_id' => $file->getKey(),
            'entity_title' => $file->confidentialTitle(),
        ]);

        return $response;
    }
}
