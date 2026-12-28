<?php

namespace App\Http\Controllers\Devices;

use App\Actions\RevokeDevice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\ListDevicesRequest;
use App\Http\Requests\Devices\RevokeDeviceRequest;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeviceController extends Controller
{
    public function index(ListDevicesRequest $request): AnonymousResourceCollection
    {
        $devices = $request->applyFilters(Device::query())->with(['user', 'approvedBy']);

        return DeviceResource::collection($request->paginate($devices));
    }

    public function revoke(RevokeDeviceRequest $request, Device $device, RevokeDevice $revokeDevice): DeviceResource
    {
        return new DeviceResource($revokeDevice->handle($device, $request->validated('reason')));
    }
}
