<?php

namespace App\Http\Controllers\Logs;

use App\Enums\AuditAction;
use App\Enums\AuditEntity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Logs\ListAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Who did what, and what it changed.
 */
class AuditLogController extends Controller
{
    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        $logs = $request->applyFilters(AuditLog::query())->with(['user', 'onBehalfOf']);

        return AuditLogResource::collection($request->paginate($logs));
    }

    /**
     * What the log can be filtered by.
     */
    public function actions(): JsonResponse
    {
        return new JsonResponse(['data' => [
            'actions' => AuditAction::options(),
            'entity_types' => AuditEntity::options(),
        ]]);
    }
}
