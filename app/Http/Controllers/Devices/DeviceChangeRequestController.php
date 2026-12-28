<?php

namespace App\Http\Controllers\Devices;

use App\Actions\DecideDeviceChange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\DecideDeviceChangeRequest;
use App\Http\Requests\Devices\ListDeviceChangeRequestsRequest;
use App\Http\Resources\DeviceChangeRequestResource;
use App\Models\DeviceChangeRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * IT's side of a phone change.
 */
class DeviceChangeRequestController extends Controller
{
    public function index(ListDeviceChangeRequestsRequest $request): AnonymousResourceCollection
    {
        $changeRequests = $request->applyFilters(DeviceChangeRequest::query())->with([
            'user.currentDevice' => ['user', 'approvedBy'],
            'oldDevice' => ['user', 'approvedBy'],
            'decidedBy',
        ]);

        return DeviceChangeRequestResource::collection($request->paginate($changeRequests));
    }

    public function decide(
        DecideDeviceChangeRequest $request,
        DeviceChangeRequest $deviceChangeRequest,
        #[CurrentUser] User $user,
        DecideDeviceChange $decideDeviceChange,
    ): DeviceChangeRequestResource {
        return new DeviceChangeRequestResource(
            $decideDeviceChange->handle($deviceChangeRequest, $request->decision(), $request->validated('reason'), $user),
        );
    }
}
