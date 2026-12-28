<?php

namespace App\Http\Controllers\Settings;

use App\Actions\SaveSettings;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSiteSettingsRequest;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class SiteSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return new JsonResponse(['data' => Setting::valuesOf(SettingGroup::Site)]);
    }

    public function update(UpdateSiteSettingsRequest $request, SaveSettings $saveSettings): JsonResponse
    {
        return new JsonResponse(['data' => $saveSettings->handle(SettingGroup::Site, $request->validated())]);
    }
}
