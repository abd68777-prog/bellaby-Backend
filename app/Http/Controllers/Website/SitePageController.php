<?php

namespace App\Http\Controllers\Website;

use App\Actions\SaveSitePage;
use App\Enums\SitePageSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateSitePageRequest;
use App\Http\Resources\SitePageResource;
use App\Models\SitePage;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

class SitePageController extends Controller
{
    public function show(SitePageSlug $slug): SitePageResource
    {
        return new SitePageResource(SitePage::of($slug));
    }

    public function update(SitePageSlug $slug, UpdateSitePageRequest $request, SaveSitePage $savePage, #[CurrentUser] User $user): SitePageResource
    {
        return new SitePageResource($savePage->handle($user, $slug, $request->validated()));
    }
}
