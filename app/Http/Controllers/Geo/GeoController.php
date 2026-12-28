<?php

namespace App\Http\Controllers\Geo;

use App\Http\Controllers\Controller;
use App\Http\Resources\GeoTreeResource;

class GeoController extends Controller
{
    public function __invoke(): GeoTreeResource
    {
        return GeoTreeResource::current();
    }
}
