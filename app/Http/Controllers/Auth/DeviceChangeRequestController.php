<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RequestDeviceChange;
use App\Auth\DeviceTicket;
use App\Auth\RepAccess;
use App\Enums\DeviceChangeRequestStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StoreDeviceChangeRequest;
use App\Http\Resources\DeviceChangeStatusResource;
use App\Models\DeviceChangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The representative's side of a phone change. The phone has no session yet:
 * its `device_token` stands for it.
 */
class DeviceChangeRequestController extends Controller
{
    public function __construct(private readonly RepAccess $repAccess) {}

    public function store(StoreDeviceChangeRequest $request, RequestDeviceChange $requestDeviceChange): JsonResponse
    {
        $ticket = DeviceTicket::read($request->validated('device_token'));

        // The contract names no 403 here; signing in again tells the reason.
        $isRefused = $ticket === null
            || $this->repAccess->denialFor($ticket->user, $ticket->deviceIdentifier) !== null
            || $ticket->user->boundDevice()?->identifier === $ticket->deviceIdentifier;

        if ($isRefused) {
            throw ApiException::forField(
                ErrorCode::ValidationFailed,
                'device_token',
                __('validation.exists', ['attribute' => __('validation.attributes.device_token')]),
            );
        }

        $changeRequest = $requestDeviceChange->handle($ticket, $request->validated('note'));

        return (new DeviceChangeStatusResource($changeRequest))->response()->setStatusCode(201);
    }

    public function show(Request $request): DeviceChangeStatusResource
    {
        $deviceToken = $request->query('device_token');
        $ticket = is_string($deviceToken) ? DeviceTicket::read($deviceToken) : null;

        if ($ticket === null) {
            throw new ApiException(ErrorCode::NotFound);
        }

        return DB::transaction(function () use ($ticket): DeviceChangeStatusResource {
            // The lock hands the session over once, also to two requests at once.
            $changeRequest = DeviceChangeRequest::query()
                ->where(['user_id' => $ticket->user->id, 'device_identifier' => $ticket->deviceIdentifier])
                ->latest('id')
                ->lockForUpdate()
                ->first();

            // Approved before this ticket: a past change, not the one it asks about.
            if ($changeRequest === null || $changeRequest->decided_at?->isBefore($ticket->issuedAt) && $changeRequest->status === DeviceChangeRequestStatus::Approved) {
                throw new ApiException(ErrorCode::NotFound);
            }

            return new DeviceChangeStatusResource($changeRequest, $this->issueSession($changeRequest));
        });
    }

    private function issueSession(DeviceChangeRequest $changeRequest): ?string
    {
        $device = $changeRequest->user->boundDevice();

        $isReady = $changeRequest->status === DeviceChangeRequestStatus::Approved
            && $changeRequest->session_issued_at === null
            && $device?->identifier === $changeRequest->device_identifier
            && $this->repAccess->denialFor($changeRequest->user, $changeRequest->device_identifier) === null;

        if (! $isReady) {
            return null;
        }

        $changeRequest->forceFill(['session_issued_at' => now()])->save();

        return $device->issueToken()->plainTextToken;
    }
}
