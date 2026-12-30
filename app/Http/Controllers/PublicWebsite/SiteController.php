<?php

namespace App\Http\Controllers\PublicWebsite;

use App\Enums\SettingGroup;
use App\Enums\SitePageSlug;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicSitePageResource;
use App\Models\Setting;
use App\Models\SitePage;
use Illuminate\Http\JsonResponse;

class SiteController extends Controller
{
    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => Setting::valuesOf(SettingGroup::Site)]);
    }

    public function page(SitePageSlug $slug): PublicSitePageResource
    {
        return new PublicSitePageResource(SitePage::of($slug)->load([
            'featuredItems' => fn ($items) => $items->onSite()->with('image'),
        ]));
    }
}
