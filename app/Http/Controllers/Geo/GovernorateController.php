<?php

namespace App\Http\Controllers\Geo;

use App\Actions\SaveGovernorate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Geo\StoreGovernorateRequest;
use App\Http\Requests\Geo\UpdateGovernorateRequest;
use App\Http\Resources\GeoTreeResource;
use App\Models\Governorate;
use Illuminate\Http\JsonResponse;

class GovernorateController extends Controller
{
    public function store(StoreGovernorateRequest $request, SaveGovernorate $saveGovernorate): JsonResponse
    {
        $saveGovernorate->create([...$request->validated(), 'region_id' => $request->integer('region_id')]);

        return GeoTreeResource::current()->response()->setStatusCode(201);
    }

    public function update(UpdateGovernorateRequest $request, Governorate $governorate, SaveGovernorate $saveGovernorate): GeoTreeResource
    {
        $changes = $request->validated();

        if (isset($changes['region_id'])) {
            $changes['region_id'] = (int) $changes['region_id'];
        }

        $saveGovernorate->update($governorate, $changes);

        return GeoTreeResource::current();
    }
}
