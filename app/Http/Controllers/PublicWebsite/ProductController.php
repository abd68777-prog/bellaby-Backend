<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicProductResource;
use App\Models\Item;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PublicProductResource::collection(Item::query()->onSite()->with('image')->orderBy('name')->orderBy('id')->get());
    }

    public function show(string $slug): PublicProductResource
    {
        return new PublicProductResource(Item::query()->onSite()->where('site_slug', $slug)->firstOrFail());
    }
}
