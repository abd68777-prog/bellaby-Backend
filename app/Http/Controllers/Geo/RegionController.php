<?php

namespace App\Http\Controllers\Geo;

use App\Actions\SaveRegion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Geo\StoreRegionRequest;
use App\Http\Requests\Geo\UpdateRegionRequest;
use App\Http\Resources\GeoTreeResource;
use App\Models\Region;
use Illuminate\Http\JsonResponse;

class RegionController extends Controller
{
    public function store(StoreRegionRequest $request, SaveRegion $saveRegion): JsonResponse
    {
        $saveRegion->create([...$request->validated(), 'country_id' => $request->integer('country_id')]);

        return GeoTreeResource::current()->response()->setStatusCode(201);
    }

    public function update(UpdateRegionRequest $request, Region $region, SaveRegion $saveRegion): GeoTreeResource
    {
        $saveRegion->update($region, $request->validated());

        return GeoTreeResource::current();
    }
}
