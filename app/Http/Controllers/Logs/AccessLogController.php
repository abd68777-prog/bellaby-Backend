<?php

namespace App\Http\Controllers\Logs;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logs\ListAccessLogsRequest;
use App\Http\Resources\AccessLogResource;
use App\Models\AccessLog;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Who opened which confidential file.
 */
class AccessLogController extends Controller
{
    public function __invoke(ListAccessLogsRequest $request): AnonymousResourceCollection
    {
        return AccessLogResource::collection($request->paginate($request->applyFilters(AccessLog::query())->with('user')));
    }
}
